<?php

namespace App\Http\Controllers\Api\Juntra\Server;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Fortune\WebLinkGuard;
use App\Services\FortuneAffiliateService;
use App\Services\FortuneWebLinkService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Passport\Bridge\User as PassportUser;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nyholm\Psr7\Factory\Psr17Factory;

/**
 * 🌳 (2026-12-21) ทางลัด "ดูผังแม่หมอ" จากแชท LINE/FB ตรงไปเว็บจันทรา
 *
 * เจ้าของสั่ง: กดดูผังจากไลน์/เฟซบุ๊กแล้วต้องเข้า จันทรา.online ได้ทันที ล็อกอินเลย
 * ไม่อ้อมผ่าน main.thaiprompt.online + หน้า OAuth หลายทอด
 *
 * ลำดับ:
 *   1. บอทส่งลิงก์ จันทรา.online/go/mlm?tk=<token เดิมของ FortuneWebLinkService ปลายทาง /mlm>
 *   2. เว็บจันทรายิงมาที่นี่ (เซิร์ฟเวอร์ต่อเซิร์ฟเวอร์ — ลูกค้าไม่เห็น)
 *      POST /api/v1/juntra/server/web-links/redeem {tk, redirect_uri}
 *   3. ที่นี่ตรวจ token ด้วยด่านเดียวกับ gateway เดิม → หา/สร้างบัญชีลูกค้า → ออก authorization code
 *      ให้ client ของเว็บจันทรา (redirect_uri ต้องตรงที่ลงทะเบียน)
 *   4. เว็บจันทราแลก code ที่ /oauth/token ตาม callback SSO เดิมทุกอย่าง → ล็อกอิน → /mlm
 *
 * ตอบ 200 {data: {status, code?, to?}}
 *   authorized = ได้ code · expired / used / invalid / denied / disabled / busy / error = ไม่ได้ (เว็บถอยไป SSO ปกติ)
 *
 * ความปลอดภัย (ด่านเดียวกับ WebFortuneGatewayController — กฎอยู่ที่ WebLinkGuard):
 *   - ลายเซ็น HMAC + วันหมดอายุของ token · รับเฉพาะ LINE/FB · ปลายทางต้องเป็นหน้าผัง (/mlm, /mlm/...)
 *   - FB ใช้ได้ครั้งเดียว (jti) · LINE กดซ้ำได้ภายในอายุ token เหมือนลิงก์ LINE เดิม
 *   - ห้ามออก code ให้บัญชีทีมงาน / ระงับ / ต้องใช้ 2FA
 */
class WebLinkController extends Controller
{
    public const PSID_LOCK_SECONDS = 15;

    public const PSID_LOCK_WAIT_SECONDS = 8;

    public function redeem(Request $request, FortuneWebLinkService $links, WebLinkGuard $guard): JsonResponse
    {
        $data = $request->validate([
            'tk' => ['required', 'string', 'max:4096'],
            'redirect_uri' => ['required', 'string', 'max:255'],
        ]);

        $payload = $links->verifyToken($data['tk']);
        if ($payload === null) {
            $relaxed = $links->verifyToken($data['tk'], true);

            return $this->status(($relaxed && ! empty($relaxed['expired'])) ? 'expired' : 'invalid');
        }

        // ทางลัดนี้มีไว้ดูผังจากแชทเท่านั้น — ปลายทางอื่น (ห้องแชท/จ่ายเงิน) ใช้ gateway เดิม
        if (! in_array($payload['p'], ['line', 'facebook'], true)
            || ! FortuneWebLinkService::isNetworkPath($payload['to'] ?? null)) {
            return $this->status('invalid');
        }

        if (! $links->networkLinksEnabled()) {
            return $this->status('disabled');
        }

        $isFacebook = $payload['p'] === 'facebook';
        $jti = $isFacebook ? (string) $payload['j'] : null;
        if ($jti !== null && ! $guard->claimJti($jti, (int) $payload['exp'])) {
            return $this->status('used');
        }

        try {
            $user = Cache::lock('wf:psid:'.$payload['u'], self::PSID_LOCK_SECONDS)
                ->block(self::PSID_LOCK_WAIT_SECONDS, fn () => app(FortuneAffiliateService::class)
                    ->resolveOrCreateWebUser($payload['p'], $payload['u'], $payload['pg'] ?? null));
        } catch (LockTimeoutException $e) {
            $guard->releaseJti($jti);

            return $this->status('busy');
        } catch (\Throwable $e) {
            $guard->releaseJti($jti);
            Log::error('Juntra web-link: resolveOrCreateWebUser ล้มเหลว', [
                'platform' => $payload['p'],
                'error' => $e->getMessage(),
            ]);

            return $this->status('error');
        }

        if (! $user instanceof User) {
            $guard->releaseJti($jti);

            return $this->status('error');
        }

        // token ถูกเผาไปแล้วตั้งใจ (เหมือน gateway) — บัญชีทีมงานต้องไปล็อกอินเองด้วยรหัสผ่าน
        if ($guard->isDeniedAccount($user)) {
            Log::warning('Juntra web-link: ปฏิเสธบัญชีที่ไม่ใช่ลูกค้า', ['user_id' => $user->id]);

            return $this->status('denied');
        }

        $code = $this->issueCode(
            (string) $request->attributes->get('juntra_client_id'),
            $data['redirect_uri'],
            (string) $user->getKey()
        );
        if ($code === null) {
            $guard->releaseJti($jti);

            return $this->status('error');
        }

        if ($jti !== null) {
            $guard->setJtiOwner($jti, (int) $user->id);
        }

        Log::info('Juntra web-link: ออก code ทางลัดดูผัง', [
            'user_id' => $user->id,
            'platform' => $payload['p'],
            'to' => $payload['to'],
        ]);

        return response()->json(['data' => [
            'status' => 'authorized',
            'code' => $code,
            'to' => $payload['to'],
        ]])->header('Cache-Control', 'no-store');
    }

    /**
     * ออก authorization code ผ่าน AuthorizationServer ของ Passport (ทางเดียวกับปุ่ม "อนุญาต" บนหน้า consent)
     *
     * ไม่เขียนแถว oauth_auth_codes เอง — ให้ league ตรวจ client / redirect_uri / scope และเข้ารหัส code ตามปกติ
     */
    protected function issueCode(string $clientId, string $redirectUri, string $userId): ?string
    {
        $client = $clientId !== '' ? Passport::client()->newQuery()->find($clientId) : null;
        if ($client === null || (bool) $client->revoked) {
            return null;
        }

        try {
            $factory = new Psr17Factory;
            $psr = $factory->createServerRequest('GET', '/oauth/authorize')->withQueryParams([
                'response_type' => 'code',
                'client_id' => (string) $client->getKey(),
                'redirect_uri' => $redirectUri,
                'scope' => 'read profile email',
                'state' => bin2hex(random_bytes(16)),
            ]);
            $server = app(AuthorizationServer::class);
            $authRequest = $server->validateAuthorizationRequest($psr);
            $authRequest->setUser(new PassportUser($userId));
            $authRequest->setAuthorizationApproved(true);
            $response = $server->completeAuthorizationRequest($authRequest, $factory->createResponse());

            parse_str((string) parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $query);
            $code = $query['code'] ?? null;

            return is_string($code) && $code !== '' ? $code : null;
        } catch (OAuthServerException $e) {
            // redirect_uri ไม่ตรงที่ลงทะเบียน ฯลฯ — ไม่บอกรายละเอียดออกไป
            Log::warning('Juntra web-link: ออก code ไม่ได้', ['client_id' => $clientId, 'error' => $e->getErrorType()]);

            return null;
        }
    }

    private function status(string $status): JsonResponse
    {
        return response()->json(['data' => ['status' => $status]])->header('Cache-Control', 'no-store');
    }
}
