<?php

namespace Tests\Database;

use App\Shared\Rbac\RbacService;
use Tests\TestCase;

final class SharedRbacTest extends TestCase
{
    use Hr4Parity;

    public function test_roles_matrix_and_user_roles_match_legacy(): void
    {
        $expected = $this->legacy('demo.admin', <<<'PHP'
            $rbac = new Atiera\Shared\Rbac\RbacService();
            $out = ['counts' => $rbac->rolesWithCounts(), 'matrix' => $rbac->matrixRoles(), 'permissions' => $rbac->permissions(),
                    'grants' => $rbac->grants(), 'users' => $rbac->users('', ''), 'search' => $rbac->users('demo', '')];
            PHP);
        $rbac = app(RbacService::class);
        $users = static fn (array $rows): array => array_map(static fn (array $u): array => ['role_ids' => implode(',', $u['role_ids'])] + $u, $rows);
        $actual = [
            'counts' => $rbac->rolesWithCounts(),
            'matrix' => $rbac->matrixRoles(),
            'permissions' => $rbac->permissions(),
            'grants' => $rbac->grants(),
            'users' => $users($rbac->users('', '')),
            'search' => $users($rbac->users('demo', '')),
        ];
        $legacy = json_decode(json_encode($expected), true);
        // The legacy list returns every roles column; the new one only what the page shows.
        $legacy['counts'] = array_map(static fn (array $r): array => array_intersect_key($r, array_flip(['role_id', 'name', 'description', 'users', 'perms'])), $legacy['counts']);
        foreach (['users', 'search'] as $key) {
            $legacy[$key] = array_map(static fn (array $u): array => ['role_ids' => (string) $u['role_ids']] + $u, $legacy[$key]);
        }
        $this->assertNotEmpty($legacy['permissions']);
        $this->assertEquals($legacy, json_decode(json_encode($actual), true));
    }
}
