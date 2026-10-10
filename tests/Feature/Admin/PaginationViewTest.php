<?php

namespace Tests\Feature\Admin;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

/**
 * BUG-242: `->links()` pagers must render Bootstrap 5 markup (styled by Tabler). Laravel's default Tailwind view is not
 * styled here, so desktop users saw only « Previous / Next » with no page numbers or result count.
 */
class PaginationViewTest extends TestCase
{
    public function test_pagers_render_bootstrap_markup_with_page_numbers(): void
    {
        $pager = new LengthAwarePaginator(range(1, 10), 100, 10, 2, ['path' => '/admin/x']);
        $html = $pager->links()->toHtml();

        $this->assertStringContainsString('class="pagination', $html);
        $this->assertStringContainsString('page=3', $html, 'numbered page links are present');
        $this->assertStringNotContainsString('sm:hidden', $html, 'no Tailwind-only markup');
    }
}
