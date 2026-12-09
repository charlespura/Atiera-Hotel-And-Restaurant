<?php

use Atiera\Shared\Helpdesk\TicketService;

require_once APP_ROOT . '/app/System/hr.php';
hr_require('helpdesk.create');
$me = hr_me();
$tickets = (new TicketService())->myTickets((string) $me['user_id']);
require APP_ROOT . '/resources/views/shared/helpdesk/my-tickets.php';
