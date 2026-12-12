<?php

namespace Tests\Database;

use App\Shared\Rbac\AuditTrailService;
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

    public function test_audit_trail_lists_match_legacy(): void
    {
        $filters = ['q' => '', 'actor' => '', 'module' => '', 'group' => '', 'status' => '', 'channel' => '', 'from' => '2026-01-01', 'to' => '2026-12-31'];
        $expected = $this->legacy('demo.admin', <<<'PHP'
            require_once APP_ROOT . '/app/System/audit.php';
            $a = new Atiera\Shared\Rbac\AuditTrailService();
            $f = ['q' => '', 'actor' => '', 'module' => '', 'group' => '', 'status' => '', 'channel' => '', 'from' => '2026-01-01', 'to' => '2026-12-31'];
            [$w, $p] = $a->where($f, app_audit_groups());
            [$w2, $p2] = $a->where(['group' => 'login', 'q' => 'a'] + $f, app_audit_groups());
            $out = ['channels' => $a->channels(), 'stats' => $a->stats($w, $p, []), 'entries' => array_column($a->entries($w, $p, 30), 'audit_id'),
                    'login' => array_column($a->entries($w2, $p2, 30), 'audit_id'), 'users' => $a->users(), 'modules' => $a->modules()];
            PHP);
        $audit = app(AuditTrailService::class);
        [$w, $p] = $audit->where($filters);
        [$w2, $p2] = $audit->where(['group' => 'login', 'q' => 'a'] + $filters);
        $actual = ['channels' => $audit->channels(), 'stats' => $audit->stats($w, $p), 'entries' => array_column($audit->entries($w, $p, 30), 'audit_id'),
            'login' => array_column($audit->entries($w2, $p2, 30), 'audit_id'), 'users' => $audit->users(), 'modules' => $audit->modules()];
        $legacy = json_decode(json_encode($expected), true);
        $legacy['stats'] = array_map('intval', $legacy['stats']);
        $this->assertNotEmpty($legacy['users']);
        $this->assertEquals($legacy, json_decode(json_encode($actual), true));
    }
}
