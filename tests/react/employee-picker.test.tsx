import { describe, expect, it } from 'vitest';
import { matchOptions, optionsFromMap, PICKER_LIMIT } from '@/components/erp/employee-picker';

const options = optionsFromMap({
    '1': 'Fiona Finance (EMP-009 · Finance)',
    '2': 'José Cruz (EMP-030 · Kitchen)',
    '3': 'Balerie Forro (002556ff)',
});

describe('matchOptions', () => {
    it('matches every word in any order', () => {
        expect(matchOptions(options, 'fin fiona').rows.map((row) => row.value)).toEqual(['1']);
    });
    it('ignores case and accents', () => {
        expect(matchOptions(options, 'JOSE').total).toBe(1);
    });
    it('searches by code and department', () => {
        expect(matchOptions(options, 'emp-030').rows[0].value).toBe('2');
        expect(matchOptions(options, 'kitchen').total).toBe(1);
    });
    it('shows everything for an empty query and caps the rows', () => {
        const many = Array.from({ length: 120 }, (_, i) => ({ value: String(i), label: `Person ${i}` }));
        const result = matchOptions(many, '');
        expect(result.rows).toHaveLength(PICKER_LIMIT);
        expect(result.total).toBe(120);
    });
});
