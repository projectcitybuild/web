<template>
    <li
        class="relative pb-6 ps-7 last:pb-0 before:absolute before:start-[5px] before:top-3 before:bottom-0 before:w-px before:bg-border last:before:hidden"
    >
        <span
            aria-hidden="true"
            class="absolute start-0 top-1.5 size-3 rounded-full border-2 border-primary bg-surface"
        />
        <slot />
    </li>
</template>
