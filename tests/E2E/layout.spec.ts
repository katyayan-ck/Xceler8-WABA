import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

/**
 * Phone width + labels (to-do Q6, 04-10): at 390px the main screens must not scroll sideways (wide tables scroll inside
 * their card — xl-ui.css overrides Backpack's `overflow: visible` on .table-responsive), and every visible form control
 * on the platform screens has a label (xl-ui.js links legacy labels / adds aria-labels). Needs E2E_USER / E2E_PASSWORD.
 */
const user = process.env.E2E_USER ?? '';
const password = process.env.E2E_PASSWORD ?? '';

const SCREENS = [
    'admin/dashboard', 'admin/sales/enquiry', 'admin/sales/enquiry/create', 'admin/sales/quotation', 'admin/sales/booking',
    'admin/sales/booking/create', 'admin/utils/help', 'admin/utils/tasks', 'admin/utils/tickets', 'admin/utils/inbox',
    'admin/edit-account-info', 'admin/pricing/price-list', 'admin/utils/support/mine',
];
const LABELLED = ['admin/utils/tasks', 'admin/utils/tickets', 'admin/utils/inbox', 'admin/edit-account-info', 'admin/utils/support/mine'];

test.use({ viewport: { width: 390, height: 900 } });

test('main screens fit a phone and platform forms are labelled', async ({ page }) => {
    test.skip(!user || !password, 'Set E2E_USER and E2E_PASSWORD to run the layout checks.');
    await signIn(page);

    for (const path of SCREENS) {
        // 'load', not 'networkidle': pages keep polling (notification bell, idle heartbeat), so the network is never idle
        const response = await page.goto(path, { waitUntil: 'load' });
        if ((response?.status() ?? 0) >= 400) {
            continue;   // the account may lack the permission; the smoke spec covers errors
        }
        await page.waitForTimeout(300);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        expect(overflow, `${path} scrolls sideways at 390px`).toBeLessThanOrEqual(2);

        if (LABELLED.includes(path)) {
            const unlabelled = await page.evaluate(() => [...document.querySelectorAll(
                'input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea',
            )].filter((el) => {
                const box = el.getBoundingClientRect();
                if (box.width === 0 || el.closest('.ag-root-wrapper, .select2-container, .flatpickr-calendar')) return false;
                return !((el.id && document.querySelector(`label[for="${CSS.escape(el.id)}"]`)) || el.closest('label')
                    || el.getAttribute('aria-label') || el.getAttribute('aria-labelledby'));
            }).map((el) => el.outerHTML.slice(0, 80)));
            expect(unlabelled, `${path} has controls without a label`).toEqual([]);
        }
    }
});
