<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}>();

const label = (l: string) =>
    l.replace('&laquo; Previous', 'السابق').replace('Next &raquo;', 'اللي بعده').replace('pagination.previous', 'السابق').replace('pagination.next', 'اللي بعده');
</script>

<template>
    <div v-if="total > 0" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-4 py-3 text-sm text-slate-500">
        <span>بيعرض {{ from }}–{{ to }} من {{ total.toLocaleString('en-US') }}</span>
        <div class="flex flex-wrap gap-1">
            <template v-for="(l, i) in links" :key="i">
                <Link
                    v-if="l.url"
                    :href="l.url"
                    preserve-scroll
                    :class="[
                        'rounded-md px-2.5 py-1 text-xs',
                        l.active ? 'bg-teal-700 text-white' : 'text-slate-600 hover:bg-slate-100',
                    ]"
                    v-html="label(l.label)"
                />
                <span v-else class="px-2.5 py-1 text-xs text-slate-300" v-html="label(l.label)" />
            </template>
        </div>
    </div>
</template>
