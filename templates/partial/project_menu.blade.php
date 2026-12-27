@php
    $config = \Alxarafe\Infrastructure\Persistence\Config::getConfig();
    $blogEnabled = filter_var($config->blog->enabled ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;

    $socialLinks = [
        'GitHub' => [$config->social->github ?? null, 'fab fa-github'],
        'LinkedIn' => [$config->social->linkedin ?? null, 'fab fa-linkedin'],
        'Twitter / X' => [$config->social->twitter ?? null, 'fab fa-twitter'],
        'Instagram' => [$config->social->instagram ?? null, 'fab fa-instagram'],
        'Facebook' => [$config->social->facebook ?? null, 'fab fa-facebook'],
    ];

    // Get dynamic menu
    $headMenu = \Modules\Chascarrillo\Model\Menu::getBySlug('header-menu');
    $headMenuItems = $headMenu ? ($headMenu->items ?? collect()) : collect();

    if (!$blogEnabled) {
        $headMenuItems = $headMenuItems->filter(function ($item) {
            $url = (string) ($item->url ?? '');
            return !str_starts_with($url, '/blog') && !str_contains($url, 'controller=Blog');
        });
    }
@endphp

<nav class="alx-navbar navbar-expand-md d-flex align-items-center flex-wrap flex-md-nowrap w-100" aria-label="Menú principal">
    <a class="alx-navbar-brand d-flex align-items-center text-decoration-none fw-bold" href="/">
        <i class="fas fa-cubes me-2"></i>
        <span>{{ $config->main->appName ?? 'Chascarrillo' }}</span>
    </a>

    <button class="btn btn-sm d-md-none ms-auto order-1 order-md-0" type="button" data-bs-toggle="collapse" data-bs-target="#chascarrillo-main-nav" aria-controls="chascarrillo-main-nav" aria-expanded="false" aria-label="Menú principal">
        <i class="fas fa-bars" aria-hidden="true"></i>
    </button>
    <div id="chascarrillo-main-nav" class="collapse navbar-collapse d-md-flex flex-grow-1 order-3 order-md-0">
    <ul class="alx-navbar-nav d-flex flex-column flex-md-row align-items-start align-items-md-center list-unstyled mb-0 gap-1 ms-md-3">
        @foreach($headMenuItems as $item)
            @if($item->children && $item->children->count() > 0)
                <li class="nav-item dropdown d-flex flex-wrap align-items-center">
                    <a class="alx-nav-link px-2 py-1 rounded" href="{{ $item->url ?? '#' }}">
                        @if($item->icon)<i class="{{ $item->icon }} me-1"></i>@endif {{ $item->label }}
                    </a>
                    <button type="button" class="alx-nav-link dropdown-toggle dropdown-toggle-split border-0 bg-transparent ps-0 pe-2 py-1" id="navDrop{{ $item->id }}" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Submenú: {{ $item->label }}"></button>
                    <ul class="dropdown-menu shadow border-0" aria-labelledby="navDrop{{ $item->id }}">
                        @foreach($item->children as $child)
                            <li><a class="dropdown-item" href="{{ $child->url }}" target="{{ $child->target ?? '_self' }}" rel="noopener noreferrer">{{ $child->label }}</a></li>
                        @endforeach
                    </ul>
                </li>
            @else
                <li class="nav-item">
                    <a class="alx-nav-link px-2 py-1 rounded" href="{{ $item->url ?? '#' }}" target="{{ $item->target ?? '_self' }}" rel="noopener noreferrer">
                        @if($item->icon)<i class="{{ $item->icon }} me-1"></i>@endif {{ $item->label }}
                    </a>
                </li>
            @endif
        @endforeach
    </ul>
    </div>
    <div class="alx-navbar-tools header-tools d-flex align-items-center gap-2 ms-auto order-2 order-md-0">
        @foreach($socialLinks as $label => [$url, $icon])
            @if(is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true))
                <a class="social-link text-secondary" href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $label }}" title="{{ $label }}"><i class="{{ $icon }}" aria-hidden="true"></i></a>
            @endif
        @endforeach
    </div>
</nav>
