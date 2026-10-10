import { expect, type Page } from '@playwright/test';

/**
 * Shared E2E helpers. Credentials come only from the environment (E2E_USER / E2E_PASSWORD), never from files.
 * Note: Playwright traces / failure logs record what was typed — keep test-results/ local (git-ignored) and use a
 * dedicated test account.
 */
export const credentials = {
    user: process.env.E2E_USER ?? '',
    password: process.env.E2E_PASSWORD ?? '',
};

/** Sign in through the login form and wait for the dashboard (generous wait: the local server can be slow). */
export async function signIn(page: Page): Promise<void> {
    await page.goto('admin/login', { waitUntil: 'domcontentloaded' });
    await page.locator('#username').fill(credentials.user);
    await page.locator('#password').fill(credentials.password);
    await page.getByRole('button', { name: /login/i }).click();
    await expect(page).toHaveURL(/admin\/(dashboard|home)/, { timeout: 30_000 });
}
