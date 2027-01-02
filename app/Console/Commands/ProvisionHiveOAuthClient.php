<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Laravel\Passport\ClientRepository;

/**
 * 🐝 (2027-01-02) สร้าง OAuth2 client ให้ชุมชน "รังไทยพร้อม" — รันครั้งเดียวบน prod หลัง deploy
 *
 *   php artisan oauth:provision-hive-client
 *
 * เป็นเว็บของเราเองและได้แค่รหัสผู้ใช้ จึงข้ามหน้าขออนุญาต (skip_authorization = true แบบจันทรา)
 * secret เขียนลงไฟล์ 0600 ครั้งเดียว — ไม่ echo ออก stdout/log
 */
class ProvisionHiveOAuthClient extends Command
{
    protected $signature = 'oauth:provision-hive-client
                            {--redirect=https://tphive.thaiprompt.online/auth/callback : callback URI ของรังไทยพร้อม}';

    protected $description = '🐝 สร้าง OAuth2 client (auth_code, ไม่มีหน้าขออนุญาต) ให้รังไทยพร้อม';

    public function handle(ClientRepository $clients): int
    {
        $redirect = trim((string) $this->option('redirect'));

        // ข้ามหน้าขออนุญาต = ต้องเป็นโดเมนของเราเท่านั้น
        if (! preg_match('#^https://([a-z0-9-]+\.)+thaiprompt\.online/auth/callback$#', $redirect)) {
            $this->error('--redirect ต้องเป็น https://<ชื่อ>.thaiprompt.online/auth/callback');

            return self::FAILURE;
        }

        if (method_exists($clients, 'createAuthorizationCodeGrantClient')) {
            $client = $clients->createAuthorizationCodeGrantClient('รังไทยพร้อม', [$redirect], true);
        } else {
            // create(userId, name, redirect, provider, personalAccess, password, confidential)
            $client = $clients->create(null, 'รังไทยพร้อม', $redirect, 'oauth_users', false, false, true);
        }

        $plainSecret = $client->plainSecret ?? $client->secret;
        $client->forceFill(['skip_authorization' => true])->save();

        $dir = storage_path('app/private');
        File::ensureDirectoryExists($dir, 0700);
        $file = $dir.'/hive-oauth-'.date('Ymd_His').'.json';
        $old = umask(0077);
        File::put($file, json_encode([
            'client_id' => (string) $client->getKey(),
            'client_secret' => $plainSecret,
        ], JSON_PRETTY_PRINT));
        umask($old);

        $this->info('✅ สร้าง client ของรังไทยพร้อมสำเร็จ');
        $this->line('   client_id : '.$client->getKey());
        $this->line('   ไฟล์      : '.$file.' (0600 มี secret อยู่ข้างใน ใช้แล้วลบทิ้ง)');

        return self::SUCCESS;
    }
}
