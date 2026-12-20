import { expect, test } from '@playwright/test';

test('staff can open password recovery and sign in with a seeded account', async ({
    page,
}) => {
    await page.goto('/');
    await page
        .locator('#loginForm a[href="/shared/user/forgot-password.php"]')
        .click();
    await expect(page.locator('input[name="email"]')).toBeVisible();

    await page.goto('/');
    await page.locator('#username').fill('demo.employee');
    await page.locator('#password').fill('Demo@12345');
    await page.locator('#terms').check();
    await page.locator('#submitBtn').click();
    await expect(page).toHaveURL(/\/shared\/dashboard\/?$/);
    await expect(page.locator('body')).toContainText(/dashboard/i);
});
