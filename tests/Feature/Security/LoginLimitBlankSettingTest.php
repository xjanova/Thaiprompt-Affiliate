<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\Admin\SecurityController;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * เว้นว่างช่องตัวเลขในหน้าความปลอดภัย ต้องไม่ทำให้ทั้งเว็บเข้าสู่ระบบไม่ได้
 */
class LoginLimitBlankSettingTest extends TestCase
{
    public function test_blank_env_values_fall_back_to_defaults(): void
    {
        $keys = ['RATE_LIMIT_LOGIN_MAX_ATTEMPTS', 'RATE_LIMIT_LOGIN_DECAY_MINUTES', 'RATE_LIMIT_LOGIN_LOCKOUT_MINUTES', 'AUTO_BAN_FAILED_LOGIN_THRESHOLD'];
        $before = array_intersect_key($_ENV, array_flip($keys));
        foreach ($keys as $key) {
            $_ENV[$key] = $_SERVER[$key] = '';
        }

        try {
            $limit = require config_path('ratelimit.php');
            $ban = require config_path('autoban.php');
        } finally {
            foreach ($keys as $key) {
                unset($_ENV[$key], $_SERVER[$key]);
                if (isset($before[$key])) {
                    $_ENV[$key] = $_SERVER[$key] = $before[$key];
                }
            }
        }

        $this->assertSame(['max_attempts' => 5, 'decay_minutes' => 15, 'lockout_minutes' => 30], array_intersect_key($limit['login'], ['max_attempts' => 1, 'decay_minutes' => 1, 'lockout_minutes' => 1]));
        $this->assertGreaterThan(0, $ban['failed_login']['threshold']);
    }

    public function test_blank_numbers_keep_the_env_lines(): void
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'env-'.uniqid();
        mkdir($dir);
        file_put_contents($dir.'/.env', "RATE_LIMITING_ENABLED=false\nRATE_LIMIT_LOGIN_MAX_ATTEMPTS=7\n");
        $base = base_path();
        $this->app->setBasePath($dir);

        try {
            $method = new \ReflectionMethod(SecurityController::class, 'updateEnvFileRateLimit');
            $method->invoke(
                $this->app->make(SecurityController::class),
                Request::create('/', 'PUT', ['rate_limiting_enabled' => '1', 'rate_limit_login_max_attempts' => null, 'rate_limit_login_lockout_minutes' => '45'])
            );
            $env = file_get_contents($dir.'/.env');
        } finally {
            $this->app->setBasePath($base);
            unlink($dir.'/.env');
            rmdir($dir);
        }

        $this->assertStringContainsString("RATE_LIMITING_ENABLED=true\nRATE_LIMIT_LOGIN_MAX_ATTEMPTS=7\n", $env);
        $this->assertStringContainsString('RATE_LIMIT_LOGIN_LOCKOUT_MINUTES=45', $env);
        $this->assertStringNotContainsString("DECAY_MINUTES=\n", $env);
    }
}
