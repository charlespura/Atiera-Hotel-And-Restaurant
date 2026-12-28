import { writeFile } from 'node:fs/promises';
import { expect, test } from '@playwright/test';
import type { Page, TestInfo } from '@playwright/test';

/** One paper as the printer gets it: its words, and a PDF that must be a single 80 mm page. */
async function printed(page: Page, info: TestInfo, button: string) {
    await page.getByRole('button', { name: button, exact: true }).click();
    await page.waitForFunction(
        () => (window as unknown as { prints: number }).prints === 1,
    );
    await page.emulateMedia({ media: 'print' }); // only what is really on the paper
    const words = await page.locator('.pos-print-receipt').innerText();
    expect(words).toContain('ATIERA');
    const pdf = await page.pdf({
        preferCSSPageSize: true,
        printBackground: true,
    });
    await writeFile(info.outputPath(`${info.attachments.length}.pdf`), pdf);
    info.attachments.push({ name: button, contentType: 'application/pdf' });
    await page.emulateMedia({ media: null });
    const text = pdf.toString('latin1');
    expect(text.match(/\/Type\s*\/Page\b/g)).toHaveLength(1);
    // The browser takes the paper off the page once it is printed, so the next one is a new copy.
    await page.evaluate(() => {
        (window as unknown as { prints: number }).prints = 0;
        window.dispatchEvent(new Event('afterprint'));
    });
    await expect(page.locator('.pos-print-receipt')).toHaveCount(0);
    return words;
}

async function openTable(page: Page, table: string) {
    await page.goto('/core2/restaurant/pos');
    await page.locator('.pos-table', { hasText: table }).click();
    await page
        .locator('.pos-guests')
        .getByRole('button', { name: '2', exact: true })
        .click();
    for (const dish of [
        /Chicken adobo/,
        /Chicken adobo/,
        /Grilled chicken/,
        /Mango shake/,
    ]) {
        await page.locator('.pos-dish', { hasText: dish }).click();
    }
    await expect(page.locator('.pos-totals:not([data-busy])')).toContainText(
        '₱1,180.00',
    );
}

test('a server prints the bill, the receipt, a reprint and a room slip', async ({
    page,
}, info) => {
    test.setTimeout(120_000);
    page.setDefaultTimeout(15_000);
    await page.addInitScript(() => {
        const shared = window as unknown as { prints: number };
        shared.prints = 0;
        window.print = () => {
            shared.prints += 1;
        };
    });
    await page.goto('/');
    await page.locator('#username').fill('demo.server');
    await page.locator('#password').fill('Demo@12345');
    await page.locator('#terms').check();
    await page.locator('#submitBtn').click();
    await expect(page).toHaveURL(/\/shared\/dashboard\/?$/);

    // The privacy notice every new account answers once.
    await page.getByLabel('I have read this privacy notice.').check();
    await page.getByLabel('No, do not use face recognition for me.').check();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Your privacy at ATIERA')).toBeHidden();

    await openTable(page, 'B1');
    await page.getByRole('button', { name: 'Senior / PWD' }).click();
    await page.getByLabel('Name on the ID').fill('Lola Santos');
    await page.getByLabel('ID number').fill('QC-2020-12345');
    await page.getByRole('button', { name: 'Give the discount' }).click();
    await expect(page.locator('.pos-totals')).toContainText('Lola Santos');
    await page.screenshot({ path: info.outputPath('bill-screen.png') });

    const bill = await printed(page, info, 'Print bill');
    expect(bill).toContain('Not paid yet');
    expect(bill).not.toMatch(/reprint/i);

    await page.getByRole('button', { name: 'Pay', exact: true }).click();
    await page.getByLabel('Cash received').fill('2000');
    await page.getByRole('button', { name: /^Take ₱/ }).click();
    const receipt = await printed(page, info, 'Print receipt');
    expect(receipt).toContain('₱2,000.00');
    expect(receipt).toContain('Lola Santos');
    expect(receipt).not.toContain('QC-2020');
    expect(receipt).not.toMatch(/reprint/i);
    expect(await printed(page, info, 'Print receipt')).toMatch(
        /reprint · copy 2/i,
    );
    await page.screenshot({ path: info.outputPath('receipt-screen.png') });

    await openTable(page, 'B2');
    await page.getByRole('button', { name: 'Pay', exact: true }).click();
    await page.getByRole('radio', { name: 'Charge to room' }).check();
    await page
        .getByLabel('In-house guest')
        .selectOption({ label: 'Room D102 · John Miller' });
    await page.getByRole('button', { name: /to the room$/ }).click();
    const slip = await printed(page, info, 'Print room slip');
    expect(slip).toContain("Guest's signature");
    expect(slip).toContain('D102');
    expect(slip).toContain('John Miller');
});
