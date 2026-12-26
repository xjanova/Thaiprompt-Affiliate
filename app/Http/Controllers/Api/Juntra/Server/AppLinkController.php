<?php

namespace App\Http\Controllers\Api\Juntra\Server;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Passport\Bridge\User as PassportUser;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nyholm\Psr7\Factory\Psr17Factory;

/**
 * 🔗 (2026-11-16) เว็บจันทรามารับ authorization code หลังลูกค้ากดอนุญาตในแอพ Thaiprompt
 *
 *   POST /api/v1/juntra/server/app-link/claim {ticket_hash: 64 hex, redirect_uri}
 *        (ด่าน juntra.server — token client_credentials ของ client SSO จันทราเท่านั้น)
 *        200 {data: {status: authorized, code}} · {status: pending} = ลูกค้ายังไม่กดอนุญาต
 *        · {status: expired} = หมดเวลา/รับไปแล้ว
 *
 * code ออกให้ client ที่ยิงมาเอง (juntra_client_id จากด่าน) ด้วย redirect_uri ที่ลงทะเบียนไว้
 *   ⇒ เว็บจันทราแลก token ที่ /oauth/token ด้วย client_secret ตามปกติ (ได้ refresh token เหมือน SSO เดิม)
 * รับได้ครั้งเดียว — อัปเดต claimed_at แบบมีเงื่อนไขก่อนออก code (สองคำขอพร้อมกันได้ code แค่ฝั่งเดียว)
 */
class AppLinkController extends Controller
{
    public function claim(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ticket_hash' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'redirect_uri' => ['required', 'string', 'max:255'],
        ]);

        $row = DB::table('juntra_app_links')->where('ticket_hash', $data['ticket_hash'])->first();
        if ($row === null) {
            return $this->status('pending');
        }

        $claimed = DB::table('juntra_app_links')->where('id', $row->id)
            ->whereNull('claimed_at')->where('expires_at', '>', now())
            ->update(['claimed_at' => now(), 'updated_at' => now()]);
        if ($claimed !== 1) {
            return $this->status('expired');
        }

        // ผู้ใช้ถูกลบ/ระงับระหว่างรอ = ไม่ออก code
        $user = User::query()->find($row->user_id);
        if ($user === null || ! empty($user->blocked_at)) {
            return $this->status('expired');
        }

        $clientId = (string) $request->attributes->get('juntra_client_id');
        $code = $this->issueCode($clientId, $data['redirect_uri'], (string) $row->user_id);
        if ($code === null) {
            return response()->json(['message' => 'ออก code ไม่สำเร็จ'], 422);
        }

        return response()->json(['data' => ['status' => 'authorized', 'code' => $code]])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * ออก authorization code ผ่าน AuthorizationServer ของ Passport (ทางเดียวกับปุ่ม "อนุญาต" บนหน้า consent)
     *
     * ไม่เขียนแถว oauth_auth_codes เอง — ให้ league ตรวจ client/redirect/scope และเข้ารหัส code ตามปกติ
     */
    private function issueCode(string $clientId, string $redirectUri, string $userId): ?string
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
            Log::warning('Juntra app-link: ออก code ไม่ได้', ['client_id' => $clientId, 'error' => $e->getErrorType()]);

            return null;
        }
    }

    private function status(string $status): JsonResponse
    {
        return response()->json(['data' => ['status' => $status]])->header('Cache-Control', 'no-store');
    }
}
