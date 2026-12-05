<?php

declare(strict_types=1);

namespace App\Services\IAM;

use App\Models\IAM\Permission;

/**
 * The view ↔ action rule of a screen (DEC-174, owner 17-10): any action of a process (`sls.bkng.payment`, `org.brch.ed`)
 * needs that process's view (`sls.bkng.vw`, `org.brch.vw`), so a designation or user that gets an action gets the view
 * too. (The other half — removing a view removes the process's actions — is what the forms do when a view or a menu
 * item is unticked; on save, an action always brings its view back rather than being dropped.)
 *
 *   app(PermissionDependencyService::class)->withViews(['org.brch.ed']);   // ['org.brch.ed', 'org.brch.vw']
 */
final class PermissionDependencyService
{
    /** The view activity of a process. */
    public const VIEW = 'vw';

    /** @var array<string, true>|null every permission code that exists */
    private ?array $known = null;

    /**
     * The codes plus the view of every process one of them acts on (only views that exist as permissions).
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public function withViews(array $codes): array
    {
        $out = array_values(array_unique(array_map('strval', $codes)));
        foreach ($out as $code) {
            $view = $this->viewOf($code);
            if ($view !== null && ! in_array($view, $out, true)) {
                $out[] = $view;
            }
        }

        return $out;
    }

    /**
     * A user's override diff with the rule applied to the effective set (designation + added − removed): a view an
     * effective action needs is taken off `removed`, or added to `added` when the designation lacks it.
     *
     * @param  list<string>  $roleCodes
     * @param  list<string>  $added
     * @param  list<string>  $removed
     * @return array{added: list<string>, removed: list<string>}
     */
    public function normaliseOverrides(array $roleCodes, array $added, array $removed): array
    {
        $effective = array_values(array_diff(array_unique(array_merge($roleCodes, $added)), $removed));
        foreach (array_diff($this->withViews($effective), $effective) as $view) {
            if (in_array($view, $removed, true)) {
                $removed = array_values(array_diff($removed, [$view]));
            }
            if (! in_array($view, $roleCodes, true) && ! in_array($view, $added, true)) {
                $added[] = $view;
            }
        }

        return ['added' => $added, 'removed' => $removed];
    }

    /** The view permission an action needs (`sls.bkng.payment` → `sls.bkng.vw`); null for a view or when none exists. */
    public function viewOf(string $code): ?string
    {
        $parts = explode('.', $code);
        if (count($parts) !== 3 || $parts[2] === self::VIEW) {
            return null;
        }
        $view = $parts[0].'.'.$parts[1].'.'.self::VIEW;
        $this->known ??= array_fill_keys(Permission::query()->pluck('name')->all(), true);

        return isset($this->known[$view]) ? $view : null;
    }
}
