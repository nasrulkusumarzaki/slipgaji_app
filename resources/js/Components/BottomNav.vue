<script setup>
import { Link, usePage } from '@inertiajs/vue3';

defineProps({
    unreadCount: {
        type: Number,
        default: 0,
    },
});

const page = usePage();
const items = [
    { href: '/dashboard', label: 'Beranda', icon: 'M3 10.5 12 3l9 7.5M5 9v11h14V9M9 20v-6h6v6' },
    { href: '/pekerjaan', label: 'Pekerjaan', icon: 'M3 8h18v12H3zM8 8V5h8v3M3 12h18M10 12v2h4v-2' },
    { href: '/absensi', label: 'Absensi', icon: 'M8 3v3m8-3v3M4 10h16M5 5h14a1 1 0 0 1 1 1v14H4V6a1 1 0 0 1 1-1Zm3 9h3m-3 3h7' },
    { href: '/slip', label: 'Slip', icon: 'M6 3h9l4 4v14H6zM14 3v5h5m-9 4h6m-6 4h6' },
    { href: '/profil', label: 'Profil', icon: 'M20 21a8 8 0 0 0-16 0m8-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z' },
];

const aktif = (href) => page.url === href || page.url.startsWith(href + '/') || page.url.startsWith(href + '?');
</script>

<template>
    <!-- HP: pil kaca melayang di bawah. Desktop (lg): sidebar kiri. -->
    <nav aria-label="Menu utama" class="menu">
        <Link href="/dashboard" class="brand" aria-label="Slip Gaji, ke Beranda">
            <img src="/icons/slipgaji-logo-sidebar.png" alt="" width="40" height="40" class="h-10 w-10 shrink-0" />
            SLIP GAJI
        </Link>

        <Link
            v-for="item in items"
            :key="item.href"
            :href="item.href"
            class="item"
            :class="{ 'is-active': aktif(item.href) }"
            :aria-current="aktif(item.href) ? 'page' : undefined"
        >
            <span class="icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" width="22" height="22" aria-hidden="true">
                    <path :d="item.icon" />
                </svg>
                <span v-if="item.href === '/dashboard' && unreadCount" class="badge">
                    {{ unreadCount > 9 ? '9+' : unreadCount }}
                </span>
            </span>
            <span class="label">{{ item.label }}</span>
        </Link>
    </nav>
</template>

<style scoped>
/* ---------- HP: pil kaca di bawah ---------- */
.menu {
    position: fixed;
    left: 50%;
    bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px));
    transform: translateX(-50%);
    z-index: 40;
    display: flex;
    gap: 2px;
    width: min(92vw, 28rem);
    padding: 6px;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.9);
    border: 1px solid rgba(255, 255, 255, 0.7);
    box-shadow: 0 8px 32px rgba(22, 21, 19, 0.12);
}
@supports ((-webkit-backdrop-filter: blur(1px)) or (backdrop-filter: blur(1px))) {
    .menu {
        background: rgba(255, 255, 255, 0.6);
        -webkit-backdrop-filter: blur(20px) saturate(160%);
        backdrop-filter: blur(20px) saturate(160%);
    }
}
.brand { display: none; }
.item {
    flex: 1;
    min-height: 52px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
    border-radius: 9999px;
    color: #6b675f;
    font-size: 11px;
    line-height: 1;
    transition: background-color 200ms, color 200ms, box-shadow 200ms;
}
.item:hover { color: #161513; }
.item:focus-visible { outline: 2px solid #161513; outline-offset: 2px; }
.item.is-active {
    background: #fff;
    color: #161513;
    font-weight: 600;
    box-shadow: 0 1px 4px rgba(22, 21, 19, 0.1);
}
.icon { position: relative; display: inline-flex; }
.badge {
    position: absolute;
    top: -6px;
    right: -10px;
    min-width: 16px;
    height: 16px;
    padding: 0 4px;
    border-radius: 9999px;
    background: #dc2626;
    color: #fff;
    font-size: 10px;
    font-weight: 600;
    line-height: 16px;
    text-align: center;
}

/* ---------- Desktop: sidebar kiri ---------- */
@media (min-width: 1024px) {
    .menu {
        top: 0;
        bottom: 0;
        left: 0;
        transform: none;
        flex-direction: column;
        gap: 4px;
        width: 16rem;
        padding: 2rem 1.25rem 1.5rem;
        border: 0;
        border-radius: 0 1.5rem 1.5rem 0;
        background: transparent;
        box-shadow: none;
        -webkit-backdrop-filter: none;
        backdrop-filter: none;
    }
    .brand {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 2rem;
        padding: 0 0.75rem;
        font-size: 14px;
        font-weight: 600;
        letter-spacing: 0.04em;
        color: #161513;
    }
    .brand-logo {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 40px;
        height: 40px;
        border-radius: 9999px;
        background: #161513;
        color: #fff;
    }
    .item {
        flex: none;
        flex-direction: row;
        justify-content: flex-start;
        gap: 1rem;
        min-height: 48px;
        padding: 0 1rem;
        font-size: 14px;
    }
    .item:hover { background: rgba(255, 255, 255, 0.6); }
    .item.is-active { font-weight: 500; }
    .badge { top: -6px; right: -12px; }
}

@media (prefers-reduced-motion: reduce) {
    .item { transition: none; }
}
</style>