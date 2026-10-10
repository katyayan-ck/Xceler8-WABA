import { expect, test } from '@playwright/test';
import { credentials, signIn } from './helpers';

/**
 * DEC-118: row actions are icon buttons whose tooltip (from the registry) explains them — on hover and on keyboard
 * focus — and they still do their job. Uses the Users list (the E2E account holds `org.user.vw`).
 * Needs E2E_USER / E2E_PASSWORD.
 */
test('row action icons show their tooltip and still work', async ({ page }) => {
    test.skip(!credentials.user || !credentials.password, 'Set E2E_USER and E2E_PASSWORD.');
    await signIn(page);
    await page.goto('admin/org/user', { waitUntil: 'domcontentloaded' });

    const view = page.locator('.ag-row[row-index="0"] .xl-row-action[data-xl-action="view"]');
    await expect(view).toBeVisible({ timeout: 30_000 });
    await expect(view).toHaveAttribute('aria-label', 'View');
    await expect(view.locator('i.la-eye')).toBeVisible();

    // hover → the registry tooltip
    await view.hover();
    const tip = page.locator('.xl-tip .tooltip-inner');
    await expect(tip).toHaveText(/View — open the full record/);

    // moving away hides it
    await page.mouse.move(5, 5);
    await expect(page.locator('.xl-tip')).toHaveCount(0);

    // keyboard focus shows it too
    await view.focus();
    await expect(tip).toHaveText(/View — open the full record/);

    // and the icon still navigates
    await view.click();
    await expect(page).toHaveURL(/admin\/org\/user\/\d+\/show/, { timeout: 30_000 });
});
