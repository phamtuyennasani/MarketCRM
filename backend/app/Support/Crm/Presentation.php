<?php

namespace App\Support\Crm;

final class Presentation
{
    /** @return array<string, array{enabled: bool, routes: list<string>}> */
    private static function modules(): array
    {
        return config('crm_ui.modules', []);
    }

    public static function enabled(string $module): bool
    {
        return (bool) config("crm_ui.modules.{$module}.enabled", false);
    }

    public static function office(): bool
    {
        foreach (self::modules() as $module) {
            if ($module['enabled'] && request()->routeIs(...$module['routes'])) {
                return true;
            }
        }

        return false;
    }

    /** @param view-string $legacy
     * @return view-string
     */
    public static function view(string $legacy, string $module): string
    {
        $view = self::enabled($module)
            ? str_replace('livewire.', 'livewire.office.', $legacy)
            : $legacy;
        if (! view()->exists($view)) {
            throw new \LogicException("Presentation view does not exist: {$view}");
        }

        return $view;
    }

    /** @return list<string> Browser patterns for presentation boundaries, never authorization. */
    public static function officePaths(): array
    {
        $patterns = [];
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            foreach (self::modules() as $module) {
                if (! $module['enabled'] || ! collect($module['routes'])->contains(fn ($pattern) => str($route->getName() ?? '')->is($pattern))) {
                    continue;
                }
                $pattern = '^';
                foreach (explode('/', $route->uri()) as $segment) {
                    $parameter = str_starts_with($segment, '{');
                    $pattern .= $parameter && str_ends_with($segment, '?}') ? '(?:/[^/]+)?' : '/'.($parameter ? '[^/]+' : preg_quote($segment, '~'));
                }
                $patterns[] = $pattern.'/?$';
                break;
            }
        }

        return array_values(array_unique($patterns));
    }
}
