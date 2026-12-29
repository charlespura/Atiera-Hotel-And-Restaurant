<?php

namespace Tests\Database;

use App\Models\User;
use App\Shared\Helpdesk\HelpdeskReportService;
use App\Shared\Helpdesk\SlaService;
use App\Shared\Helpdesk\TicketService;
use App\Support\ListPage;
use Tests\TestCase;

final class SharedHelpdeskTest extends TestCase
{
    use Hr4Parity;

    public function test_dashboard_queue_and_sla_rules_match_legacy(): void
    {
        $expected = $this->legacy('demo.admin', <<<'PHP'
            $out = ['dashboard' => (new Atiera\Shared\Helpdesk\HelpdeskReportService())->dashboard(),
                    'rules' => (new Atiera\Shared\Helpdesk\SlaService())->rules(),
                    'queue' => array_column((new Atiera\Shared\Helpdesk\TicketService())->queue(), 'ticket_no')];
            PHP);
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $actual = [
            'dashboard' => app(HelpdeskReportService::class)->dashboard(),
            'rules' => app(SlaService::class)->rules(),
            'queue' => array_column(app(TicketService::class)->queue($admin, new ListPage(size: 1000))['rows'], 'ticket_no'),
        ];
        $this->assertNotEmpty($expected['rules']);
        $this->assertEquals(json_decode(json_encode($expected), true), json_decode(json_encode($actual), true));
    }
}
