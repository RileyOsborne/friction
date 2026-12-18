@props(['size' => 'text-2xl'])

<span {{ $attributes->merge(['class' => "font-title leading-none tracking-tight inline-flex items-baseline select-none {$size}"]) }}><span class="text-white">FRIC</span><span class="text-friction ml-[0.03em]">TION</span></span>
