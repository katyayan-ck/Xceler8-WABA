<?php

declare(strict_types=1);

namespace App\Support\Translation;

use App\Services\Utils\LabelOverrideService;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;

/**
 * The translation loader with the form-label overrides on top (DEC-212): loads a language file as usual, then replaces
 * each overridden key with its text from Utilities → Form labels (`LabelOverrideService::overrides()`, cached). Only
 * application files (no package namespace) are touched; anything else is passed through.
 */
final class OverridingLoader implements Loader
{
    /** Inject `Loader`. */
    public function __construct(private readonly Loader $files) {}

    /**
     * @param  string  $locale
     * @param  string  $group
     * @param  string|null  $namespace
     * @return array<string, mixed>
     */
    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->files->load($locale, $group, $namespace);
        if (($namespace !== null && $namespace !== '*') || $group === '*') {
            return $lines;
        }
        foreach (app(LabelOverrideService::class)->overrides()[$locale][$group] ?? [] as $key => $text) {
            Arr::set($lines, $key, $text);
        }

        return $lines;
    }

    /**
     * @param  string  $namespace
     * @param  string  $hint
     */
    public function addNamespace($namespace, $hint): void
    {
        $this->files->addNamespace($namespace, $hint);
    }

    /** @param  string  $path */
    public function addJsonPath($path): void
    {
        $this->files->addJsonPath($path);
    }

    /** @return array<string, string> */
    public function namespaces()
    {
        return $this->files->namespaces();
    }
}
