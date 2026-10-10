import { expect, test, type Browser, type Page } from '@playwright/test';
import { signIn as signInPage } from './helpers';

/**
 * My account → Security → Sessions & devices (to-do S9, DEC-107): two browsers signed in as the same user; one signs
 * the other out from the card (confirm dialog accepted) and the other lands on the login page at its next page load.
 * Needs E2E_USER / E2E_PASSWORD (a test account).
 */
const user = process.env.E2E_USER ?? '';
const password = process.env.E2E_PASSWORD ?? '';

async function signIn(browser: Browser, baseURL: string | undefined): Promise<Page> {
    const context = await browser.newContext({ baseURL });
    const page = await context.newPage();
    await signInPage(page);

    return page;
}

test('sessions card: signing out another browser ends it on its next page load', async ({ browser, baseURL }) => {
    test.skip(!user || !password, 'Set E2E_USER and E2E_PASSWORD.');
    const first = await signIn(browser, baseURL);
    const second = await signIn(browser, baseURL);

    // the first browser's own row id (its "This browser" row), so the second signs out exactly that one
    await first.goto('admin/edit-account-info?tab=security');
    const firstId = await first.locator('#tab-security tbody tr', { has: first.getByText('This browser', { exact: true }) }).getAttribute('data-session-id');
    expect(firstId).toBeTruthy();

    await second.goto('admin/edit-account-info?tab=security');
    await expect(second.getByRole('heading', { name: 'Sessions & devices' })).toBeVisible();
    await expect(second.getByText('This browser', { exact: true })).toBeVisible();   // not "Saved in this browser only." 

    // accept the confirm and sign the first browser out from the second
    second.once('dialog', (d) => d.accept());
    // wait for the redirect back to the Security tab, then the row must be gone (the success toast fades too fast to
    // assert on reliably, notably in WebKit)
    await Promise.all([
        // the form posts to admin/account/sessions/{id} (DELETE via _method) and redirects back to the Security tab
        second.waitForResponse((r) => r.request().method() === 'POST' && /account\/sessions\/\d+/.test(r.url()), { timeout: 30_000 }),
        second.locator(`#tab-security tbody tr[data-session-id="${firstId}"]`).getByRole('button', { name: 'Sign out' }).click(),
    ]);
    await expect(second.locator(`#tab-security tbody tr[data-session-id="${firstId}"]`)).toHaveCount(0);

    await first.goto('admin/edit-account-info');
    await expect(first).toHaveURL(/admin\/login/);
    await second.goto('admin/edit-account-info');
    await expect(second).toHaveURL(/edit-account-info/);   // the browser that acted stays signed in
});
