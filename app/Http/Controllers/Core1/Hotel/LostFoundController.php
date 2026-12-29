<?php

namespace App\Http\Controllers\Core1\Hotel;

use App\Core1\Hotel\LostFoundService;
use App\Models\User;
use App\Support\ListPage;
use App\Support\Lookups;
use App\Support\Me;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** CORE1 Lost & Found: reporting, storage custody, guest inquiries, matching, release, and disposal. */
final class LostFoundController
{
    public function __construct(
        private LostFoundService $lostFound,
        private Settings $settings,
    ) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('core1.lostfound.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function file(Request $request, string $item, string $kind): BinaryFileResponse
    {
        $me = Me::of(User::signedIn($request));
        $canManage = Gate::allows('lostfound.manage');
        $canDispose = Gate::allows('lostfound.dispose');
        $row = $this->lostFound->find($item);
        $col = $kind === 'letter' ? 'authorization_path' : 'photo_path';

        if (! $row || empty($row[$col]) || ! ($canManage || $canDispose || ($col === 'photo_path' && $row['reported_by'] === $me['user_id']))) {
            abort(403, 'You cannot open this file.');
        }
        $disk = Storage::disk('private_files');
        if (! $disk->exists((string) $row[$col])) {
            abort(404);
        }

        return response()->file($disk->path((string) $row[$col]));
    }

    public function index(Request $request): Response
    {
        $me = Me::of(User::signedIn($request));
        $canManage = Gate::allows('lostfound.manage');
        $canDispose = Gate::allows('lostfound.dispose');
        $canReport = Gate::allows('lostfound.report');

        $counts = ($canManage || $canDispose) ? $this->lostFound->counts() : ['to_receive' => 0, 'stored' => 0, 'matched' => 0, 'disposal' => 0, 'expiring' => 0, 'inquiries' => 0];
        $tabs = [];
        if ($canManage) {
            $storedCount = $counts['stored'] + $counts['to_receive'];
            $tabs['storage'] = $storedCount > 0 ? "Found items ($storedCount)" : 'Found items';
            $tabs['inquiries'] = $counts['inquiries'] > 0 ? "Guest inquiries ({$counts['inquiries']})" : 'Guest inquiries';
        }
        if ($canDispose) {
            $tabs['disposal'] = $counts['disposal'] > 0 ? "Disposals ({$counts['disposal']})" : 'Disposals';
        }
        if ($canManage) {
            $tabs['history'] = 'History';
        }
        if ($canReport) {
            $tabs['mine'] = 'My reports';
            $tabs['report'] = 'Report a found item';
        }
        $requested = $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : (string) array_key_first($tabs);

        $itemId = $request->string('item')->toString();
        $item = $itemId !== '' ? $this->lostFound->find($itemId) : null;
        if ($item && ! ($canManage || $canDispose || $item['reported_by'] === $me['user_id'])) {
            $item = null;
        }
        $inquiryId = $request->string('inquiry')->toString();
        $inquiry = $canManage && $inquiryId !== '' ? $this->lostFound->findInquiry($inquiryId) : null;

        $viewItem = null;
        $viewInquiry = null;
        $data = [];

        if ($item) {
            $viewItem = [
                'item' => $item + [
                    'place_label' => LostFoundService::placeLabel($item),
                    'disposal_methods' => LostFoundService::disposalMethods($item),
                ],
                'events' => $this->lostFound->events((string) $item['item_id']),
                'roomGuests' => $canManage && in_array($item['status'], ['Reported', 'In storage'], true)
                    ? $this->lostFound->roomGuests($item['room_id'] ?? null, (string) $item['found_at'])
                    : [],
                'suggestions' => $canManage && in_array($item['status'], ['Reported', 'In storage'], true)
                    ? $this->lostFound->inquiriesFor($item)
                    : [],
                'idTypes' => Lookups::types('visitor_id_type'),
                'couriers' => LostFoundService::COURIERS,
            ];
        } elseif ($inquiry) {
            $viewInquiry = [
                'inquiry' => $inquiry,
                'suggestions' => $inquiry['status'] === 'Open' ? $this->lostFound->itemsFor($inquiry) : [],
            ];
        } elseif ($tab === 'report') {
            $data = [
                'categories' => Lookups::types('lost_item_category'),
                'areas' => LostFoundService::AREAS,
                'rooms' => Lookups::rooms(),
                'outlets' => Lookups::outlets(),
                'employees' => $canManage ? Lookups::employees() : [],
                'defaultArea' => $request->filled('room_id') ? 'Room' : ($request->string('area')->toString() ?: 'Room'),
                'defaultRoomId' => $request->string('room_id')->toString(),
                'defaultFoundAt' => date('Y-m-d\TH:i'),
                'holdDays' => (int) $this->settings->get('lostfound_hold_days', '180'),
            ];
        } elseif ($tab === 'history') {
            $counts = $this->lostFound->historyCounts();
            $status = $request->string('status')->toString();
            $status = isset($counts[$status]) ? $status : '';
            $history = $this->lostFound->history($status, ListPage::from($request));
            $data = [
                'rows' => $history['rows'],
                'history' => ['status' => $status, 'counts' => $counts] + array_diff_key($history, ['rows' => true]),
                'closedInquiries' => $this->lostFound->closedInquiries(ListPage::from($request, 'closed_')),
            ];
        } elseif ($tab === 'inquiries') {
            $data = [
                'rows' => $this->lostFound->inquiries(),
                'categories' => Lookups::types('lost_item_category'),
                'sources' => LostFoundService::INQUIRY_SOURCES,
            ];
        } elseif ($tab === 'disposal') {
            $data = [
                'rows' => array_values(array_filter(
                    $this->lostFound->openItems(),
                    static fn (array $i): bool => $i['status'] === 'For disposal',
                )),
            ];
        } elseif ($tab === 'mine') {
            $data = ['rows' => $this->lostFound->reportedBy((string) $me['user_id'])];
        } else {
            $data = ['rows' => $this->lostFound->openItems()];
        }

        return Inertia::render('core1/hotel/lost-found', [
            'tabs' => $tabs,
            'tab' => $tab,
            'canManage' => $canManage,
            'canDispose' => $canDispose,
            'myUserId' => $me['user_id'],
            'viewItem' => $viewItem,
            'viewInquiry' => $viewInquiry,
            'data' => $data,
        ]);
    }

    public function report(Request $request): RedirectResponse
    {
        Gate::authorize('lostfound.report');
        $me = Me::of(User::signedIn($request));
        $canManage = Gate::allows('lostfound.manage');
        $input = $request->validate([
            'category' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:500'],
            'found_area' => ['required', 'string', 'max:30'],
            'room_id' => ['nullable', 'string', 'max:36'],
            'outlet_id' => ['nullable', 'string', 'max:36'],
            'found_place' => ['nullable', 'string', 'max:160'],
            'found_at' => ['required', 'string', 'max:20'],
            'found_by_employee_id' => ['nullable', 'string', 'max:36'],
            'notes' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'file'],
        ]);
        $new = $this->lostFound->report($me, $canManage, $input, $request->file('photo'));

        return redirect()->route('core1.lostfound.index', $canManage ? ['item' => $new['item_id']] : ['tab' => 'mine'])
            ->with('success', __('Logged as :value1. Write :value2 on a tag, attach it to the item and bring it to the Lost & Found desk.', ['value1' => $new['tag_no'], 'value2' => $new['tag_no']]));
    }

    public function receive(Request $request, string $item): RedirectResponse
    {
        $row = $this->lostFound->find($item);
        $input = $request->validate([
            'storage_location' => ['nullable', 'string', 'max:64'],
            'seal_no' => ['nullable', 'string', 'max:40'],
            'second_custodian' => ['nullable', 'string', 'max:128'],
            'cash_amount' => ['nullable', 'numeric', 'min:0'],
            'fin_receipt_no' => ['nullable', 'string', 'max:40'],
        ]);
        $this->lostFound->receive($row, Me::of(User::signedIn($request)), $input);

        return redirect()->route('core1.lostfound.index', ['item' => $item])
            ->with('success', __(':value1 is in storage.', ['value1' => $row['tag_no'] ?? '']));
    }

    public function move(Request $request, string $item): RedirectResponse
    {
        $row = $this->lostFound->find($item);
        $input = $request->validate(['storage_location' => ['required', 'string', 'max:64']]);
        $this->lostFound->move($row, Me::of(User::signedIn($request)), $input['storage_location']);

        return redirect()->route('core1.lostfound.index', ['item' => $item])
            ->with('success', __(':value1 moved.', ['value1' => $row['tag_no'] ?? '']));
    }

    public function inquiryCreate(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'source' => ['nullable', 'string', 'max:30'],
            'guest_name' => ['required', 'string', 'max:128'],
            'email' => ['nullable', 'string', 'max:128'],
            'phone' => ['nullable', 'string', 'max:40'],
            'res_no' => ['nullable', 'string', 'max:30'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:500'],
            'lost_place' => ['nullable', 'string', 'max:160'],
            'lost_on' => ['nullable', 'string', 'max:10'],
        ]);
        $source = in_array($input['source'] ?? '', LostFoundService::INQUIRY_SOURCES, true) ? (string) $input['source'] : 'Front desk';
        $inquiry = $this->lostFound->createInquiry($input, $source, Me::of(User::signedIn($request)));

        return redirect()->route('core1.lostfound.index', ['inquiry' => $inquiry['inquiry_id']])
            ->with('success', __('Inquiry :value1 saved. Possible matches are listed below.', ['value1' => $inquiry['ref_no']]));
    }

    public function inquiryFromStay(Request $request, string $item): RedirectResponse
    {
        $row = $this->lostFound->find($item);
        $input = $request->validate(['reservation_id' => ['required', 'string', 'max:36']]);
        $inquiry = $this->lostFound->inquiryFromStay($row, Me::of(User::signedIn($request)), $input['reservation_id']);
        $note = ($row['status'] ?? '') === 'In storage'
            ? 'Match it to send the guest a claim code.'
            : 'Receive the item first, then match it.';

        return redirect()->route('core1.lostfound.index', ['item' => $item])
            ->with('info', __('Inquiry :value1 for :value2. :value3', ['value1' => $inquiry['ref_no'], 'value2' => $inquiry['guest_name'], 'value3' => $note]));
    }

    public function match(Request $request, string $item): RedirectResponse
    {
        $row = $this->lostFound->find($item);
        $input = $request->validate(['inquiry_id' => ['required', 'string', 'max:36']]);
        $inquiry = $this->lostFound->findInquiry($input['inquiry_id']);
        $code = $this->lostFound->match($row, $inquiry, Me::of(User::signedIn($request)));

        $redirect = redirect()->route('core1.lostfound.index', ['item' => $item])
            ->with('success', __(':value1 matched to :value2 (:value3).', ['value1' => $row['tag_no'] ?? '', 'value2' => $inquiry['guest_name'] ?? '', 'value3' => $inquiry['ref_no'] ?? '']));
        if ($code !== null) {
            $redirect->with('warning', __('The guest has no email. Tell them their claim code by phone now; it is not shown again: :value1', ['value1' => $code]));
        }

        return $redirect;
    }

    public function unmatch(Request $request, string $item): RedirectResponse
    {
        $row = $this->lostFound->find($item);
        $input = $request->validate(['reason' => ['required', 'string', 'max:400']]);
        $this->lostFound->unmatch($row, Me::of(User::signedIn($request)), $input['reason']);

        return redirect()->route('core1.lostfound.index', ['item' => $item])
            ->with('info', __(':value1 is back in storage; the inquiry is open again.', ['value1' => $row['tag_no'] ?? '']));
    }

    public function resendCode(Request $request, string $item): RedirectResponse
    {
        $row = $this->lostFound->find($item);
        $code = $this->lostFound->resendCode($row, Me::of(User::signedIn($request)));

        return redirect()->route('core1.lostfound.index', ['item' => $item])
            ->with(
                $code === null ? 'success' : 'warning',
                $code === null
                    ? 'A new claim code was emailed to the guest.'
                    : 'Tell the guest their new claim code by phone; it is not shown again: '.$code,
            );
    }

    public function release(Request $request, string $item): RedirectResponse
    {
        $row = $this->lostFound->find($item);
        $input = $request->validate([
            'method' => ['required', 'string', 'in:Pickup,Courier'],
            'claim_code' => ['nullable', 'string', 'max:20'],
            'claimant_name' => ['nullable', 'string', 'max:128'],
            'claimant_id_type' => ['nullable', 'string', 'max:80'],
            'ship_address' => ['nullable', 'string', 'max:255'],
            'courier' => ['nullable', 'string', 'max:60'],
            'tracking_no' => ['nullable', 'string', 'max:60'],
            'authorization' => ['nullable', 'file'],
        ]);
        $note = $this->lostFound->release($row, Me::of(User::signedIn($request)), $input, $request->file('authorization'));

        return redirect()->route('core1.lostfound.index', ['item' => $item])
            ->with('success', ($row['tag_no'] ?? '').': '.$note);
    }

    public function proposeDisposal(Request $request, string $item): RedirectResponse
    {
        $row = $this->lostFound->find($item);
        $input = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->lostFound->proposeDisposal($row, Me::of(User::signedIn($request)), $input['reason']);

        return redirect()->route('core1.lostfound.index', ['item' => $item])
            ->with('info', __(':value1 is waiting for disposal approval.', ['value1' => $row['tag_no'] ?? '']));
    }

    public function decideDisposal(Request $request, string $item): RedirectResponse
    {
        $row = $this->lostFound->find($item);
        $input = $request->validate([
            'decision' => ['required', 'string', 'in:keep,dispose'],
            'method' => ['nullable', 'string', 'max:60'],
            'witness' => ['nullable', 'string', 'max:128'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $result = $this->lostFound->decideDisposal(
            $row,
            Me::of(User::signedIn($request)),
            $input['decision'] === 'keep',
            (string) ($input['method'] ?? ''),
            (string) ($input['witness'] ?? ''),
            (string) ($input['note'] ?? ''),
        );

        return redirect()->route('core1.lostfound.index', ['item' => $item])
            ->with('success', ($row['tag_no'] ?? '').': '.$result.'.');
    }

    public function inquiryClose(Request $request, string $inquiry): RedirectResponse
    {
        $row = $this->lostFound->findInquiry($inquiry);
        $input = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $this->lostFound->closeInquiry($row, (string) ($input['note'] ?? ''));

        return redirect()->route('core1.lostfound.index', ['tab' => 'inquiries'])
            ->with('info', __('Inquiry closed as not found. The guest was told.'));
    }
}
