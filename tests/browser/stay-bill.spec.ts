import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

/** Presses a print button and gives back the address of the PDF that the new tab opened. */
async function print(
    page: Page,
    button: 'Print bill' | 'Print slip',
): Promise<string> {
    const tab = page.waitForEvent('popup');
    const answer = page
        .context()
        .waitForEvent(
            'response',
            (response) =>
                /\/(bill|payment-slips\/[0-9a-f-]{36})\/[0-9a-f-]{36}$/.test(
                    response.url(),
                ) && response.status() === 200,
        );
    await page.getByRole('button', { name: button, exact: true }).click();
    await tab;
    const pdf = await answer;
    expect(pdf.headers()['content-type']).toContain('application/pdf');
    return pdf.url();
}

test('the front desk prints the bill so far, and the final bill and the payment slip after check-out', async ({
    page,
}) => {
    test.setTimeout(120_000);
    page.setDefaultTimeout(15_000);
    await page.goto('/');
    await page.locator('#username').fill('demo.frontdesk');
    await page.locator('#password').fill('Demo@12345');
    await page.locator('#terms').check();
    await page.locator('#submitBtn').click();
    await expect(page).toHaveURL(/\/shared\/dashboard\/?$/);

    // The privacy notice every new account answers once.
    await page.getByLabel('I have read this privacy notice.').check();
    await page.getByLabel('No, do not use face recognition for me.').check();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Your privacy at ATIERA')).toBeHidden();

    await page.goto('/core1/hotel/frontdesk?tab=inhouse');
    await page.getByRole('link', { name: 'Paolo Reyes' }).click();

    // The button lies in the row of tools like the others, on a computer and on a phone.
    const size = async (name: string) =>
        page.getByRole('button', { name, exact: true }).boundingBox();
    const wide = page.viewportSize() ?? { width: 1280, height: 720 };
    for (const width of [390, wide.width]) {
        await page.setViewportSize({ width, height: wide.height });
        const mine = await size('Print bill');
        const next = await size('Add a charge');
        expect(mine?.height).toBeCloseTo(next?.height ?? 0, 0);
        expect(mine?.width).toBeCloseTo(next?.width ?? 0, 0);
    }

    const soFar = await print(page, 'Print bill');
    await page.getByRole('button', { name: 'Check out', exact: true }).click();
    await page
        .getByRole('button', { name: /^Take ₱.* and check out$/ })
        .click();
    await expect(
        page.getByRole('button', { name: 'Check out', exact: true }),
    ).toBeHidden();
    expect(await print(page, 'Print bill')).not.toBe(soFar);
    // Only the payment has a slip, not the charges above it.
    expect(await print(page, 'Print slip')).toContain('/payment-slips/');

    // Days later the stay is only in Reservations, so both print from there too.
    await page.getByRole('link', { name: 'Open the reservation' }).click();
    await expect(page).toHaveURL(/\/core1\/hotel\/reservations/);
    await print(page, 'Print bill');
    await print(page, 'Print slip');
});
