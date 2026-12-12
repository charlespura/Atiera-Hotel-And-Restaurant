<?php

namespace Tests\Database;

use App\Shared\User\ProfileService;
use App\Support\Db;
use Tests\TestCase;

final class SharedProfileTest extends TestCase
{
    use Hr4Parity;

    public function test_account_and_own_details_match_legacy(): void
    {
        $script = <<<'PHP'
            require_once APP_ROOT . '/app/Shared/User/profile.php';
            require_once APP_ROOT . '/app/System/audit.php';
            $id = hr_val("SELECT user_id FROM users WHERE username = 'demo.admin'");
            $s = new Atiera\Shared\User\ProfileService($id);
            $account = $s->account();
            $out['roles'] = $account['role_names'];
            $tz = DateTimeZone::listIdentifiers();
            $form = static fn (array $o): array => $o + ['address' => 'Parity street 1', 'timezone' => 'Asia/Manila', 'locale' => 'en_PH', 'phone' => ''];
            $out['steps'] = [
                $s->saveOwnDetails($account, true, $form(['timezone' => 'Nope/Zone']), $tz, profile_locales()),
                $s->saveOwnDetails($account, false, $form(['phone' => '12']), $tz, profile_locales()),
                $s->saveOwnDetails($account, true, $form([]), $tz, profile_locales()),
            ];
            $out['saved'] = hr_one('SELECT address, timezone, locale, phone FROM user_profiles WHERE user_id = ?', [$id]);
            PHP;
        $expected = $this->legacy('demo.admin', $script);

        $id = (string) Db::val("SELECT user_id FROM users WHERE username = 'demo.admin'");
        $s = app(ProfileService::class);
        $account = $s->account($id);
        $this->assertSame($expected['roles'], $account['role_names']);
        $form = static fn (array $o): array => $o + ['address' => 'Parity street 1', 'timezone' => 'Asia/Manila', 'locale' => 'en_PH', 'phone' => ''];
        $this->assertSame($expected['steps'], [
            $s->saveOwnDetails($id, $account, true, $form(['timezone' => 'Nope/Zone'])),
            $s->saveOwnDetails($id, $account, false, $form(['phone' => '12'])),
            $s->saveOwnDetails($id, $account, true, $form([])),
        ]);
        $this->assertEquals($expected['saved'], Db::one('SELECT address, timezone, locale, phone FROM user_profiles WHERE user_id = ?', [$id]));
    }
}
