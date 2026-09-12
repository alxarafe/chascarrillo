<?php

declare(strict_types=1);

namespace Modules\Chascarrillo\Infrastructure\Http;

use Alxarafe\Infrastructure\Tools\Dispatcher\WebDispatcher as AlxarafeWebDispatcher;

final class WebDispatcher extends AlxarafeWebDispatcher
{
    public static function run(string $module, string $controller, string $method): bool
    {
        if (strcasecmp($module, 'Admin') === 0 && strcasecmp($controller, 'Migration') === 0) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo "Las migraciones por HTTP están deshabilitadas.\n";
            return false;
        }

        return parent::run($module, $controller, $method);
    }
}
