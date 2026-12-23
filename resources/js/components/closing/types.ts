import type { Amount } from '@/lib/format';

export type Month = {
    /** "2026-12" */
    month: string;
    status: 'Closed' | 'Current' | 'Open';
    latest_closed: boolean;
    revenue: number;
    expenses: number;
    last: {
        action: string;
        note: string | null;
        done_at: string;
        done_by_name: string | null;
    } | null;
};
export type Finding = { text: string; url: string | null };
export type Check = {
    month: string;
    blockers: Finding[];
    warnings: Finding[];
    earlier: number;
};

export type BankAccount = {
    account_code: string;
    name: string;
    matched_to: string | null;
    open_statements: number;
};
export type Statement = {
    statement_id: string;
    account_code: string;
    account_name?: string;
    date_from: string;
    date_to: string;
    opening_balance: Amount;
    closing_balance: Amount;
    status: 'Open' | 'Finished';
    line_count?: number;
    unmatched?: number;
    finished_at?: string | null;
    finished_by_name?: string | null;
};
/** An entry of the bank's account in the books. */
export type BookLine = {
    line_id: string;
    entry_id: string;
    entry_no: string;
    entry_date: string;
    description: string;
    memo: string | null;
    amount: Amount;
    cancel_group: string | null;
    is_auto?: number | boolean | null;
    /** Matched on a later statement. */
    later?: boolean;
};
/** A line of the bank's statement. */
export type BankLine = {
    bank_line_id: string;
    line_date: string;
    description: string;
    reference: string | null;
    amount: Amount;
    entry_id: string | null;
    entry_no: string | null;
    entry_status: string | null;
    matches: BookLine[];
};
export type StatementView = {
    statement: Statement;
    lines: BankLine[];
    open: BookLine[];
    cancelled: BookLine[][];
    unmatched: number;
    books: number;
    outstanding: number;
    difference: number;
    start_difference: number;
    start_date: string;
    is_last: boolean;
};
export type AccountOption = { value: string; label: string };
export type BankData =
    | {
          view: null;
          accounts: BankAccount[];
          account: string;
          statements: Statement[];
          next: { date_from: string | null; opening_balance: number | null };
      }
    | { view: StatementView; accountOptions: AccountOption[] };

export const base = '/fin/financials/closing';
export const cents = (amount: Amount) => Math.round(Number(amount) * 100);
