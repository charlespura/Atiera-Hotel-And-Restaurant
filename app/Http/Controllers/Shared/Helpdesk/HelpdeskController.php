<?php

namespace App\Http\Controllers\Shared\Helpdesk;

use App\Core1\Hotel\LostFoundService;
use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Shared\Helpdesk\HelpdeskReportService;
use App\Shared\Helpdesk\SlaService;
use App\Shared\Helpdesk\TicketService;
use App\Support\Access;
use App\Support\ListPage;
use App\Support\Me;
use App\Support\PrivateFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Helpdesk (legacy shared/helpdesk/: new, my-tickets, queue, ticket, admin, dashboard). Rules: App\Shared\Helpdesk.
 * Old .php links redirect (308).
 */
final class HelpdeskController
{
    private const BASE = '/shared/helpdesk';

    public function legacy(Request $request, string $page): RedirectResponse
    {
        return redirect(self::BASE.'/'.$page.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    private static function text(Request $request, string $key): string
    {
        return is_scalar($v = $request->input($key)) ? trim((string) $v) : '';
    }

    public function create(Request $request, TicketService $helpdesk, Access $access, LostFoundService $lostFound): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        abort_unless($access->can($user, 'helpdesk.create'), 403);
        $lostItemId = self::text($request, 'lost_item_id');
        $foundItem = null;
        if ($lostItemId !== '') {
            abort_unless($access->can($user, 'lostfound.manage'), 403);
            $foundItem = $lostFound->find($lostItemId);
            abort_unless($foundItem !== null, 404, 'Lost & Found item not found.');
        }
        if ($request->isMethod('post')) {
            try {
                $id = $helpdesk->create($user, $request->except('photo'), $request->file('photo'));
            } catch (RuleViolation $error) {
                return redirect(self::BASE.'/new'.($lostItemId !== '' ? '?lost_item_id='.rawurlencode($lostItemId) : ''))->with('danger', $error->getMessage());
            }

            return redirect(self::BASE.'/ticket?id='.rawurlencode($id))->with('success', __('Your request was submitted.'));
        }
        $form = ['lost_item_id' => $foundItem['item_id'] ?? '', 'title' => '', 'description' => '', 'location' => ''];
        if ($foundItem) {
            $place = LostFoundService::placeLabel($foundItem);
            $form['title'] = 'Lost & Found follow-up: '.$foundItem['tag_no'];
            $form['description'] = $foundItem['category'].' item '.$foundItem['tag_no'].' was found at '.$place.' on '.$foundItem['found_at'].'. Details: '
                .$foundItem['description'].' Current item status: '.$foundItem['status'].'.';
            $form['location'] = $place;
        }

        return Inertia::render('shared/helpdesk/new', [
            'departments' => $helpdesk->departments(),
            'categories' => array_map(static fn (array $c): array => ['category_id' => $c['category_id'], 'department_id' => $c['department_id'], 'name' => $c['name']], $helpdesk->categories()),
            'rooms' => $helpdesk->rooms(),
            'priorities' => SlaService::PRIORITIES,
            'canMarkRoom' => $helpdesk->canMarkRoomOutOfOrder($user),
            'form' => $form,
        ]);
    }

    public function myTickets(Request $request, TicketService $helpdesk, Access $access): Response
    {
        abort_unless($access->can(User::signedIn($request), 'helpdesk.create'), 403);

        return Inertia::render('shared/helpdesk/my-tickets', ['tickets' => $helpdesk->myTickets((string) User::signedIn($request)->user_id)]);
    }

    public function queue(Request $request, TicketService $helpdesk): Response
    {
        return Inertia::render('shared/helpdesk/queue', ['tickets' => $helpdesk->queue(User::signedIn($request), ListPage::from($request))]);
    }

    public function ticket(Request $request, TicketService $helpdesk, Access $access): Response|RedirectResponse|BinaryFileResponse
    {
        $user = User::signedIn($request);
        $ticket = $helpdesk->visible($user, self::text($request, 'id'));
        abort_unless($ticket !== null, 404, 'Ticket not found.');
        $back = redirect(self::BASE.'/ticket?id='.rawurlencode((string) $ticket['ticket_id']));
        if ($request->query('file') === 'photo') {
            abort_unless($ticket['attachment_path'], 404, 'Photo not found.');

            return PrivateFile::send((string) $ticket['attachment_path'], $ticket['ticket_no'].'-photo');
        }
        if ($request->isMethod('post')) {
            $internal = self::text($request, 'internal') === '1';
            try {
                switch (self::text($request, 'action')) {
                    case 'assign':
                        $helpdesk->assign($user, $ticket, self::text($request, 'employee_id') ?: null);
                        $message = ['success', 'Ticket assignment updated.'];
                        break;
                    case 'status':
                        $helpdesk->changeStatus($user, $ticket, self::text($request, 'status'), self::text($request, 'status_note'));
                        $message = ['success', 'Ticket status updated.'];
                        break;
                    case 'comment':
                        $helpdesk->comment($user, $ticket, (string) $request->input('comment', ''), $internal);
                        $message = ['success', $internal ? 'Internal note saved.' : 'Comment posted.'];
                        break;
                    case 'cancel':
                        $helpdesk->cancel($user, $ticket);
                        $message = ['info', 'Ticket cancelled.'];
                        break;
                    case 'confirm':
                        $helpdesk->confirm($user, $ticket);
                        $message = ['success', 'Resolution confirmed. The ticket is closed.'];
                        break;
                    case 'reopen':
                        $helpdesk->reopen($user, $ticket);
                        $message = ['info', 'Ticket reopened and sent back to the department.'];
                        break;
                    default:
                        throw new RuleViolation(__('Choose a valid ticket action.'));
                }
            } catch (RuleViolation $error) {
                return $back->with('danger', $error->getMessage());
            }

            return $back->with($message[0], $message[1]);
        }

        $me = Me::of($user);
        $isHandler = $helpdesk->canHandle($user, $ticket);
        $purchase = $helpdesk->linkedPurchaseRequest((string) $ticket['ticket_id']);
        $stock = $helpdesk->linkedStockRequest((string) $ticket['ticket_id']);
        $target = static fn (array $row): array => ['department_id' => $row['department_id'], 'employee_id' => $row['employee_id']];
        if ($purchase && ! ($access->can($user, 'purchase.request', $target($purchase)) || $access->can($user, 'purchase.approve', $target($purchase))
            || $access->can($user, 'budget.check') || $access->can($user, 'purchase.order'))) {
            $purchase = null;
        }
        if ($stock && ! ($access->can($user, 'inventory.request', $target($stock)) || $access->can($user, 'inventory.manage'))) {
            $stock = null;
        }
        $mine = ['department_id' => $ticket['department_id'], 'employee_id' => $me['employee_id']];
        $canAssign = $isHandler && $helpdesk->canAssign($user, $ticket);

        return Inertia::render('shared/helpdesk/ticket', [
            'ticket' => array_diff_key($ticket, ['attachment_path' => 1]) + ['has_photo' => (bool) $ticket['attachment_path']],
            'timeline' => $helpdesk->timeline($ticket, $isHandler),
            'isRequester' => $ticket['requester_user_id'] === $me['user_id'],
            'isHandler' => $isHandler,
            'canAssign' => $canAssign,
            // Without assignment permission a handler can only pick up a ticket nobody has yet.
            'canPickUp' => $isHandler && ! $canAssign && $me['employee_id'] && empty($ticket['assigned_employee_id']),
            'staff' => $canAssign ? $helpdesk->staff((string) $ticket['department_id']) : [],
            'allowedStatuses' => $isHandler && $helpdesk->canWork($user, $ticket) ? TicketService::nextStatuses((string) $ticket['status']) : [],
            'purchaseRequest' => $purchase,
            'stockRequest' => $stock,
            'canCreatePurchaseRequest' => $access->can($user, 'purchase.request', $mine),
            'canCreateStockRequest' => $access->can($user, 'inventory.request', $mine),
            'resourceRequest' => (bool) preg_match('/supply|supplies|stock|purchase|material|part/i', $ticket['title'].' '.$ticket['category_name']) || (float) ($ticket['estimated_cost'] ?? 0) > 0,
            'canSeeLostItem' => $access->can($user, 'lostfound.manage'),
        ]);
    }

    public function admin(Request $request, TicketService $helpdesk, SlaService $sla, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        abort_unless($access->can($user, 'helpdesk.admin'), 403);
        if ($request->isMethod('post')) {
            try {
                if (self::text($request, 'action') === 'category') {
                    $helpdesk->saveCategory($user, self::text($request, 'category_id') ?: null, self::text($request, 'department_id'), self::text($request, 'name'), self::text($request, 'is_active') === '1');
                    $message = 'Category saved.';
                } elseif (self::text($request, 'action') === 'sla') {
                    $helpdesk->saveSla($user, self::text($request, 'priority'), (int) self::text($request, 'response_hours'), (int) self::text($request, 'resolve_hours'));
                    $message = 'SLA rule saved.';
                } else {
                    throw new RuleViolation(__('Choose a valid helpdesk setting.'));
                }
            } catch (RuleViolation $error) {
                return redirect(self::BASE.'/admin')->with('danger', $error->getMessage());
            }

            return redirect(self::BASE.'/admin')->with('success', $message);
        }

        return Inertia::render('shared/helpdesk/admin', [
            'departments' => $helpdesk->departments(),
            'categories' => $helpdesk->categories(null, false),
            'rules' => $sla->rules(),
            'priorities' => SlaService::PRIORITIES,
        ]);
    }

    public function dashboard(Request $request, HelpdeskReportService $reports, Access $access): Response
    {
        abort_unless($access->can(User::signedIn($request), 'helpdesk.admin'), 403);

        return Inertia::render('shared/helpdesk/dashboard', $reports->dashboard());
    }
}
