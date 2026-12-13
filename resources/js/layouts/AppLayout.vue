<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { CalendarDays, CalendarPlus, LogOut, Receipt, Users } from '@lucide/vue';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Toaster } from '@/components/ui/sonner';

const page = usePage();
const user = computed(() => page.props.auth.user);
const can = computed(() => page.props.auth.can);

const nav = computed(() =>
    [
        { title: 'النهارده', href: '/today', icon: CalendarDays, show: can.value?.today },
        { title: 'المرضى', href: '/patients', icon: Users, show: can.value?.patients },
        { title: 'حجز جديد', href: '/appointments/new', icon: CalendarPlus, show: can.value?.book },
        { title: 'الفواتير', href: '/invoices', icon: Receipt, show: can.value?.invoices },
    ].filter((i) => i.show),
);

const isActive = (href: string) => page.url === href || page.url.startsWith(href + '?') || page.url.startsWith(href + '/');

const logout = () => router.post('/logout');
</script>

<template>
    <div class="flex min-h-screen bg-slate-50 text-slate-800">
        <aside class="w-60 shrink-0 border-l border-slate-200 bg-white">
            <div class="sticky top-0 flex h-screen flex-col">
            <div class="flex items-center gap-2.5 px-5 pt-5 pb-4">
                <AppLogoIcon class="size-9 text-teal-700" />
                <div class="min-w-0">
                    <div class="truncate text-base leading-tight font-bold text-slate-900">{{ page.props.name }}</div>
                    <div class="text-xs text-slate-400">نسخة ديمو مفتوحة المصدر</div>
                </div>
            </div>

            <div class="mx-4 mb-3 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">
                النهارده: <span class="font-semibold text-slate-700">{{ page.props.today }}</span>
            </div>

            <nav class="flex flex-col gap-0.5 px-3">
                <Link
                    v-for="item in nav"
                    :key="item.href"
                    :href="item.href"
                    :class="[
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors',
                        isActive(item.href) ? 'bg-teal-50 text-teal-800' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                    ]"
                >
                    <component :is="item.icon" class="size-[18px]" :stroke-width="1.8" />
                    {{ item.title }}
                </Link>
            </nav>

            <div class="mt-auto space-y-3 p-4">
                <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] leading-relaxed text-amber-800">
                    داتا وهمية بالكامل، ومش للاستخدام الطبي
                </div>
                <div v-if="user" class="flex items-center gap-3 rounded-lg border border-slate-200 p-3">
                    <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-teal-100 text-sm font-bold text-teal-800">
                        {{ user.name.replace('د. ', '').charAt(0) }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm font-semibold text-slate-800">{{ user.name }}</div>
                        <div class="truncate text-xs text-slate-500">
                            {{ user.role_label }} · {{ user.branch ?? 'الفرعين' }}
                        </div>
                    </div>
                    <button type="button" title="خروج" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-rose-600" @click="logout">
                        <LogOut class="size-4" />
                    </button>
                </div>
            </div>
            </div>
        </aside>

        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-[1400px] px-8 py-7">
                <slot />
            </div>
        </main>
        <Toaster position="top-left" rich-colors dir="rtl" />
    </div>
</template>
