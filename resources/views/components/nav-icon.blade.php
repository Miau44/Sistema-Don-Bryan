@props(['name'])
<svg {{ $attributes->merge(['class' => 'nav-icon', 'viewBox' => '0 0 24 24', 'fill' => 'none', 'stroke' => 'currentColor', 'stroke-width' => '1.7', 'stroke-linecap' => 'round', 'stroke-linejoin' => 'round', 'aria-hidden' => 'true']) }}>
    @switch($name)
        @case('home')<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-6v-7h-4v7H4a1 1 0 0 1-1-1z"/>@break
        @case('cash')<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 9h.01M17 15h.01M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z"/>@break
        @case('report')<path d="M6 3h9l4 4v14H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M14 3v5h5M8 12h8M8 16h8"/>@break
        @case('clock')<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>@break
        @case('chart')<path d="M4 19V5M4 19h17M8 15l4-4 3 2 5-6"/>@break
        @case('transfer')<path d="M4 7h15l-3-3M20 17H5l3 3"/>@break
        @case('settings')<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1a1.7 1.7 0 0 1-2.4 2.4l-.1-.1a1.7 1.7 0 0 0-2.9 1.2v.2a1.7 1.7 0 0 1-3.4 0v-.2a1.7 1.7 0 0 0-2.9-1.2l-.1.1a1.7 1.7 0 0 1-2.4-2.4l.1-.1a1.7 1.7 0 0 0-1.2-2.9H4a1.7 1.7 0 0 1 0-3.4h.2a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a1.7 1.7 0 0 1 2.4-2.4l.1.1a1.7 1.7 0 0 0 2.9-1.2V2a1.7 1.7 0 0 1 3.4 0v.2a1.7 1.7 0 0 0 2.9 1.2l.1-.1a1.7 1.7 0 0 1 2.4 2.4l-.1.1a1.7 1.7 0 0 0 1.2 2.9h.2a1.7 1.7 0 0 1 0 3.4h-.2a1.7 1.7 0 0 0-1.2 2.9Z"/>@break
        @case('branch')<path d="M5 21V5m0 0h14l-2 4 2 4H5"/>@break
        @case('drawer')<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M10 14h4"/>@break
        @case('users')<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM20 8v6M23 11h-6"/>@break
        @case('roles')<path d="M12 3 4 6v5c0 5 3.5 8.5 8 10 4.5-1.5 8-5 8-10V6z"/><path d="m9 12 2 2 4-4"/>@break
        @case('code')<path d="m8 8-4 4 4 4M16 8l4 4-4 4M14 5l-4 14"/>@break
        @case('audit')<path d="M4 4h16v13H7l-3 3z"/><path d="M8 8h8M8 12h5"/>@break
        @case('trash')<path d="M4 7h16M10 11v6M14 11v6M5 7l1 14h12l1-14M9 7V4h6v3"/>@break
        @case('profile')<circle cx="12" cy="8" r="3"/><path d="M5 20a7 7 0 0 1 14 0"/>@break
        @case('menu')<path d="M4 6h16M4 12h16M4 18h16"/>@break
        @case('chevron')<path d="m7 10 5 5 5-5"/>@break
    @endswitch
</svg>
