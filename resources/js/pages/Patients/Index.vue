<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Phone, Search, Users } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Row = {
    id: number;
    file_no: string;
    name: string;
    gender: string;
    age: number;
    phone: string | null;
    phone_normalized: string | null;
    branch: string;
    insurance: string | null;
    guardian: { id: number; name: string } | null;
};

const props = defineProps<{
    q: string;
    mode: 'latest' | 'phone' | 'name';
    normalized: string | null;
    patients: { data: Row[]; links: never[]; from: number | null; to: number | null; total: number };
}>();

const q = ref(props.q);
const search = () => router.get('/patients', q.value ? { q: q.value } : {}, { preserveState: true });
</script>

<template>
    <Head title="المرضى" />

    <PageHeader title="المرضى" subtitle="دوّر بالاسم أو التليفون أو رقم الملف. التليفون بأي شكل: ‎+20، بمسافات، أو بأرقام عربي." />

    <form class="mb-5 flex max-w-2xl gap-2" @submit.prevent="search">
        <div class="relative flex-1">
            <Search class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-slate-400" />
            <Input v-model="q" dir="auto" class="h-11 bg-white pr-9 text-base" placeholder="مثلًا: محمد أحمد، أو 0109 999 1234، أو P-000123" autofocus />
        </div>
        <Button type="submit" class="h-11 px-6">دوّر</Button>
    </form>

    <div v-if="mode === 'phone'" class="mb-4 flex items-center gap-2 rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-900">
        <Phone class="size-4" />
        <span>
            كل اللي على الرقم <b dir="ltr" class="tabular-nums">{{ normalized }}</b>:
            <b>{{ patients.total }}</b> {{ patients.total === 1 ? 'مريض' : 'مرضى' }}
            <span v-if="patients.total > 1" class="text-teal-700">(عيلة أو أكتر على نفس الرقم)</span>
        </span>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-3 text-sm text-slate-500">
            <Users class="size-4" />
            <span v-if="mode === 'latest'">آخر المرضى اللي اتسجلوا</span>
            <span v-else>نتايج البحث عن «<bdi>{{ props.q }}</bdi>»: {{ patients.total }}</span>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500">
                <tr>
                    <th class="px-4 py-2.5 text-right font-medium">رقم الملف</th>
                    <th class="px-4 py-2.5 text-right font-medium">الاسم</th>
                    <th class="px-4 py-2.5 text-right font-medium">السن</th>
                    <th class="px-4 py-2.5 text-right font-medium">التليفون (زي ما اتكتب)</th>
                    <th class="px-4 py-2.5 text-right font-medium">ولي الأمر</th>
                    <th class="px-4 py-2.5 text-right font-medium">الفرع</th>
                    <th class="px-4 py-2.5 text-right font-medium">التأمين</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <tr v-for="p in patients.data" :key="p.id" class="hover:bg-slate-50/70">
                    <td class="px-4 py-2.5 text-slate-500 tabular-nums" dir="ltr" style="text-align: right">{{ p.file_no }}</td>
                    <td class="px-4 py-2.5">
                        <Link :href="`/patients/${p.id}`" class="font-semibold text-slate-900 hover:text-teal-700">{{ p.name }}</Link>
                    </td>
                    <td class="px-4 py-2.5 text-slate-600">{{ p.age }} سنة</td>
                    <td class="px-4 py-2.5">
                        <span dir="ltr" class="tabular-nums text-slate-700">{{ p.phone ?? '—' }}</span>
                        <span v-if="p.phone && p.phone !== p.phone_normalized" class="mr-2 rounded bg-amber-50 px-1.5 py-0.5 text-[11px] text-amber-700">شكل مختلف</span>
                    </td>
                    <td class="px-4 py-2.5 text-slate-600">
                        <Link v-if="p.guardian" :href="`/patients/${p.guardian.id}`" class="hover:text-teal-700">{{ p.guardian.name }}</Link>
                        <span v-else class="text-slate-300">—</span>
                    </td>
                    <td class="px-4 py-2.5 text-slate-600">{{ p.branch }}</td>
                    <td class="px-4 py-2.5 text-slate-600">{{ p.insurance ?? '—' }}</td>
                </tr>
                <tr v-if="!patients.data.length">
                    <td colspan="7" class="px-4 py-12 text-center text-slate-400">مفيش مرضى بالبحث ده في الفرع بتاعك.</td>
                </tr>
            </tbody>
        </table>
        <Pagination :links="patients.links" :from="patients.from" :to="patients.to" :total="patients.total" />
    </div>
</template>
