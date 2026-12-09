<?php

use Atiera\Shared\Helpdesk\TicketService;

require_once APP_ROOT . '/app/System/hr.php';
$helpdesk = new TicketService();
$tickets = $helpdesk->queue();
require APP_ROOT . '/resources/views/shared/helpdesk/queue.php';
