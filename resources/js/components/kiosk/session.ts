export type Stay = { arrival: string; departure: string; guests: number };
export type Room = {
    type_id: string;
    name: string;
    nights: number;
    total: number;
};
export type Search = Stay & {
    rooms: (Room & {
        state: string;
        photo?: string;
        max_guests: number;
        amenities?: string;
        free: number;
    })[];
};
export type Cart = {
    count: number;
    subtotal: number;
    total: number;
    service_charge: number;
    lines: {
        menu_item_id: string;
        name: string;
        notes: string;
        qty: number;
        unit_price: number;
    }[];
};
export type OrderType = 'Dine-in' | 'Take-out';
export type Receipt =
    | {
          ref_no: string;
          name: string;
          type: string;
          status_url: string;
          total: number;
      }
    | (Stay & { res_no: string; room: string; nights: number; total: number });
export type Data = {
    kiosk: {
        name: string;
        enabled: boolean;
        takes_food: boolean;
        takes_rooms: boolean;
        ai: boolean;
    };
    hotel: { today: string; checkin: string; checkout: string };
    outlet: { open: boolean; name: string; hours: string } | null;
    menu: {
        id: string;
        name: string;
        category: string;
        description: string;
        photo?: string;
        price: number;
    }[];
    cart: Cart;
    order_type: OrderType;
};
export type Reply = Partial<Data> & {
    ok: boolean;
    token?: string;
    code?: string;
    error?: string;
    reply?: string;
    retry_after?: number;
    rooms?: Search;
    room_draft?: Stay & Room;
    events?: { rooms?: Search; screen?: string; cart?: boolean };
    order?: Receipt;
    request?: Receipt;
};
export type Fields = Record<string, string | number>;
export type RequestKiosk = (action: string, fields?: Fields) => Promise<Reply>;
export const peso = (n: number) =>
    new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
    }).format(n);
export function addDays(date: string, n: number) {
    const d = new Date(date + 'T00:00:00Z');
    d.setUTCDate(d.getUTCDate() + n);
    return d.toISOString().slice(0, 10);
}
export function deviceKey() {
    const params = new URLSearchParams(location.search);
    let key = (params.get('k') ?? '').toLowerCase();
    const valid = /^[a-f0-9]{32}$/;
    try {
        if (valid.test(key)) localStorage.setItem('atiera_kiosk_key', key);
        else key = localStorage.getItem('atiera_kiosk_key') ?? '';
    } catch {
        /* The link works even when storage is unavailable. */
    }
    if (params.has('k')) history.replaceState(null, '', location.pathname);
    return valid.test(key) ? key : '';
}
// Serialize session changes. An expired form token can be renewed once, never retry an ambiguous order.
export function kioskClient(
    url: string,
    key: string,
    signal: AbortSignal,
): RequestKiosk {
    let token = '';
    let queue = Promise.resolve();
    async function send(action: string, fields?: Fields): Promise<Reply> {
        for (let attempt = 0; attempt < 2; attempt++) {
            const body = fields ? new URLSearchParams({ action }) : undefined;
            for (const [k, v] of Object.entries(fields ?? {}))
                body?.set(k, String(v));
            const response = await fetch(
                body ? url : url + '?action=' + encodeURIComponent(action),
                {
                    signal,
                    method: body ? 'POST' : 'GET',
                    body,
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Kiosk-Key': key,
                        'X-CSRF-Token': token,
                    },
                },
            );
            const data = (await response.json()) as Reply;
            if (data.token) token = data.token;
            if (response.status !== 419 || !data.token || !body) return data;
        }
        return { ok: false };
    }
    return (action, fields) => {
        const result = queue
            .then(() => send(action, fields))
            .catch(() => ({ ok: false }));
        queue = result.then(() => undefined);
        return result;
    };
}
