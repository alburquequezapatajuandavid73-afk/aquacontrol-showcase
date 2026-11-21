@props(['href', 'active' => false, 'icon' => 'circle'])

<a href="{{ $href }}" @click="sidebarOpen = false"
    {{ $attributes->class([
        'group flex min-h-10 items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition',
        'bg-white/10 text-white shadow-sm ring-1 ring-white/10' => $active,
        'text-slate-300 hover:bg-white/[.07] hover:text-white' => !$active,
    ]) }}
    @if($active) aria-current="page" @endif>
    <svg class="h-[18px] w-[18px] shrink-0 {{ $active ? 'text-cyan-300' : 'text-slate-400 group-hover:text-cyan-300' }}"
        fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        @switch($icon)
            @case('home') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m2.25 12 8.954-8.955a1.125 1.125 0 0 1 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75"/> @break
            @case('sale') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.25 18.75a60 60 0 0 1 15.8 2.1 1.13 1.13 0 0 0 1.45-1.1V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75v9H3a.75.75 0 0 1 .75.75v.75h16.5v-.75A.75.75 0 0 1 21 15h.75V6H21a.75.75 0 0 1-.75-.75V4.5H3.75ZM15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/> @break
            @case('users') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M18 18.72a9.1 9.1 0 0 0 3.74-.48 3 3 0 0 0-4.68-2.72M18 18.72a6 6 0 0 0-.94-3.2M18 18.72A12 12 0 0 1 12 21a12 12 0 0 1-5.96-1.58M6 18.72a9 9 0 0 1-3.74-.48 3 3 0 0 1 4.68-2.72M6 18.72a6 6 0 0 1 .94-3.2m10.12 0A6 6 0 0 0 12 12.75a6 6 0 0 0-5.06 2.77M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/> @break
            @case('truck') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8.25 18.75a1.5 1.5 0 1 1-3 0m3 0h6m2.25 0a1.5 1.5 0 1 1 3 0m-16.25-3V5.625c0-.621.504-1.125 1.125-1.125h10.5c.621 0 1.125.504 1.125 1.125v10.5m0-7.5h2.51c.42 0 .81.234 1 .608l1.99 3.984c.08.156.12.329.12.503v2.405H16"/> @break
            @case('box') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m20.25 7.5-8.25-4.5-8.25 4.5M20.25 7.5 12 12m8.25-4.5V16.5L12 21m0-9L3.75 7.5M12 12v9M3.75 7.5v9L12 21"/> @break
            @case('flask') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9.75 3.75h4.5m-3.75 0v5.1L5.2 17.23A2.25 2.25 0 0 0 7.1 20.7h9.8a2.25 2.25 0 0 0 1.9-3.46l-5.3-8.39v-5.1M7.5 15h9"/> @break
            @case('cart') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.25 3h1.39c.51 0 .95.34 1.09.83l.38 1.42m0 0h14.9l-1.5 6H6.72M5.1 5.25l1.62 6m0 0-.65 2.6A1.13 1.13 0 0 0 7.16 15.25h10.09M8.25 19.5h.008v.008H8.25V19.5Zm7.5 0h.008v.008h-.008V19.5Z"/> @break
            @case('tag') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9.57 3.75H6.375A2.625 2.625 0 0 0 3.75 6.375V9.57c0 .696.276 1.364.769 1.856l8.25 8.25a2.625 2.625 0 0 0 3.712 0l3.195-3.195a2.625 2.625 0 0 0 0-3.712l-8.25-8.25A2.625 2.625 0 0 0 9.57 3.75ZM6.75 6.75h.008v.008H6.75V6.75Z"/> @break
            @case('clock') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/> @break
            @case('building') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3.75 21h16.5M5.25 21V5.25A2.25 2.25 0 0 1 7.5 3h9a2.25 2.25 0 0 1 2.25 2.25V21M9 7.5h.008v.008H9V7.5Zm0 3h.008v.008H9V10.5Zm0 3h.008v.008H9V13.5Zm6-6h.008v.008H15V7.5Zm0 3h.008v.008H15V10.5Zm0 3h.008v.008H15V13.5ZM9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21"/> @break
            @case('shield') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12.75 11.25 15 15 9.75m5.25-4.5c-3.08-.16-5.99-.94-8.55-2.22a.75.75 0 0 0-.4 0A24.45 24.45 0 0 1 2.75 5.25C2.75 12.9 6.34 18.23 12 20.25c5.66-2.02 9.25-7.35 9.25-15Z"/> @break
            @case('globe') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0 0c2.5-2.4 3.75-5.4 3.75-9S14.5 5.4 12 3m0 18c-2.5-2.4-3.75-5.4-3.75-9S9.5 5.4 12 3M3.6 9h16.8M3.6 15h16.8"/> @break
            @case('map') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 6.75 3.75 4.5v14.25L9 21m0-14.25 6-2.25m-6 2.25V21m6-16.5 5.25 2.25V21L15 18.75M15 4.5v14.25m0 0L9 21M6.375 8.25h.008v.008h-.008V8.25Zm5.25-1.5h.008v.008h-.008V6.75Zm6 1.5h.008v.008h-.008V8.25Z"/> @break
            @case('palette') <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4.1 13.6A8.25 8.25 0 1 1 12 20.25c-1.24 0-1.86-1.5-.98-2.38l.38-.38a1.5 1.5 0 0 0-1.06-2.56H6.6a2.5 2.5 0 0 1-2.5-1.33ZM7.5 10.5h.008v.008H7.5V10.5Zm3-3h.008v.008H10.5V7.5Zm4.5 0h.008v.008H15V7.5Zm1.5 4.5h.008v.008H16.5V12Z"/> @break
            @default <circle cx="12" cy="12" r="7" stroke-width="1.8"/>
        @endswitch
    </svg>
    <span class="truncate">{{ $slot }}</span>
    @if($active)<span class="ml-auto h-1.5 w-1.5 rounded-full bg-cyan-300"></span>@endif
</a>
