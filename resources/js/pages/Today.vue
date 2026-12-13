<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CalendarOff, ChevronLeft, ChevronRight, Clock, MessageSquareWarning, Stethoscope } from '@lucide/vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import ReasonDialog from '@/components/ReasonDialog.vue';
import StatCard from '@/components/StatCard.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';

type Appt = {
    id: number;
    when: { time: string };
    ends: string;
    status: string;
    status_label: string;
    source: string;
    patient_note: string | null;
    patient: { id: number; name: string; file_no: string; age: number };
    visit_id: number | null;
    can_manage: boolean;
    can_start: boolean;
};
type Column = {
    doctor: { id: number; name: string; specialty: string; title: string; shift: string | null };
    appointments: Appt[];
    counts: { total: number; arrived: number; done: number; no_show: number };
};

const props = defineProps<{
    date: string;
    dateLabel: string;
    isToday: boolean;
    prev: string;
    next: string;
    closed: string | null;
    branchId: number | null;
    branches: { id: number; name: string }[];
    columns: Column[];
    stats: { total: number; waiting: number; arrived: number; done: number; no_show: number; cancelled: number };
}>();

const page = usePage();
const role = computed(() => page.props.auth.user.role);
const canOpenVisit = computed(() => ['doctor', 'branch_manager', 'owner'].includes(role.value));

const go = (params: Record<string, string | number | null>) =>
    router.get('/today', { date: props.date, branch: props.branchId, ...params }, { preserveScroll: true, preserveState: false });

const act = (a: Appt, action: string) => router.post(`/appointments/${a.id}/${action}`, {}, { preserveScroll: true });

const cancelling = ref<Appt | null>(null);
const cancelError = ref<string>();
const cancel = (reason: string) => {
    if (!cancelling.value) return;
    router.post(`/appointments/${cancelling.value.id}/cancel`, { by: 'patient', reason }, {
        preserveScroll: true,
        onSuccess: () => (cancelling.value = null),
        onError: (e) => (cancelError.value = e.reason),
    });
};
</script>

<template>
    <Head title="النهارده" />

    <PageHeader :title="isToday ? 'حجوزات النهارده' : 'الحجوزات'" :subtitle="dateLabel">
        <div v-if="branches.length" class="flex rounded-lg border border-slate-200 bg-white p-0.5">
            <button
                v-for="b in branches"
                :key="b.id"
                :class="['rounded-md px-3 py-1.5 text-sm', b.id === branchId ? 'bg-teal-700 text-white' : 'text-slate-600 hover:bg-slate-100']"
                @click="go({ branch: b.id })"
            >
                {{ b.name }}
            </button>
        </div>
        <div class="flex items-center rounded-lg border border-slate-200 bg-white p-0.5">
            <button class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100" title="اليوم اللي قبله" @click="go({ date: prev })">
                <ChevronRight class="size-4" />
            </button>
            <button class="rounded-md px-3 py-1 text-sm text-slate-700 hover:bg-slate-100" @click="go({ date: null })">النهارده</button>
            <button class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100" title="اليوم اللي بعده" @click="go({ date: next })">
                <ChevronLeft class="size-4" />
            </button>
        </div>
    </PageHeader>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <StatCard label="كل الحجوزات" :value="stats.total" />
        <StatCard label="مستنيين" :value="stats.waiting" tone="text-slate-700" />
        <StatCard label="وصلوا" :value="stats.arrived" tone="text-sky-700" />
        <StatCard label="خلصوا" :value="stats.done" tone="text-emerald-700" />
        <StatCard label="مجوش" :value="stats.no_show" tone="text-rose-600" />
        <StatCard label="اتلغوا" :value="stats.cancelled" tone="text-slate-400" />
    </div>

    <div v-if="closed" class="flex flex-col items-center gap-3 rounded-2xl border border-dashed border-slate-300 bg-white py-16 text-center">
        <CalendarOff class="size-10 text-slate-300" />
        <div class="text-lg font-semibold text-slate-700">{{ closed }}</div>
        <Button variant="outline" @click="go({ date: next })">شوف اليوم اللي بعده</Button>
    </div>

    <div v-else-if="!columns.length" class="rounded-2xl border border-dashed border-slate-300 bg-white py-16 text-center text-slate-500">
        مفيش دكاترة شغالين اليوم ده.
    </div>

    <div v-else :class="['grid grid-cols-[repeat(auto-fit,minmax(215px,1fr))] items-start gap-3', columns.length === 1 ? 'max-w-2xl' : '']">
        <section v-for="col in columns" :key="col.doctor.id" class="flex min-w-0 flex-col rounded-2xl border border-slate-200 bg-white">
            <header class="border-b border-slate-100 px-4 py-3">
                <div class="flex items-center gap-2">
                    <Stethoscope class="size-4 text-teal-700" />
                    <span class="truncate font-semibold text-slate-900">{{ col.doctor.name }}</span>
                </div>
                <div class="mt-1 flex items-center justify-between text-xs text-slate-500">
                    <span>{{ col.doctor.specialty }}</span>
                    <span v-if="col.doctor.shift" dir="ltr" class="tabular-nums">{{ col.doctor.shift }}</span>
                </div>
                <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs whitespace-nowrap">
                    <span class="text-slate-600">{{ col.counts.total }} حجز</span>
                    <span class="text-emerald-700">{{ col.counts.done }} خلص</span>
                    <span class="text-sky-700">{{ col.counts.arrived }} وصل</span>
                    <span class="text-rose-600">{{ col.counts.no_show }} مجاش</span>
                </div>
            </header>

            <ol class="flex flex-col divide-y divide-slate-100">
                <li v-if="!col.appointments.length" class="px-4 py-6 text-center text-sm text-slate-400">مفيش حجوزات</li>
                <li
                    v-for="a in col.appointments"
                    :key="a.id"
                    :class="['px-3 py-3', a.status.startsWith('cancelled') ? 'opacity-50' : '', a.status === 'arrived' ? 'bg-sky-50/60' : '']"
                >
                    <div class="flex items-start gap-3">
                        <div class="flex w-11 shrink-0 flex-col items-center rounded-lg bg-slate-50 py-1">
                            <Clock class="size-3 text-slate-400" />
                            <span class="text-sm font-semibold tabular-nums text-slate-800">{{ a.when.time }}</span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <Link :href="`/patients/${a.patient.id}`" class="block truncate text-sm font-semibold text-slate-900 hover:text-teal-700" :title="a.patient.name">
                                {{ a.patient.name }}
                            </Link>
                            <div class="mt-0.5 truncate text-xs text-slate-500">
                                <span dir="ltr">{{ a.patient.file_no }}</span> · {{ a.patient.age }} سنة
                            </div>
                            <div v-if="a.patient_note" class="mt-1.5 flex gap-1.5 rounded-md bg-amber-50 px-2 py-1 text-xs text-amber-900">
                                <MessageSquareWarning class="mt-0.5 size-3 shrink-0" />
                                <span class="break-words">{{ a.patient_note }}</span>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                <StatusBadge :status="a.status" :label="a.status_label" />
                                <template v-if="a.can_manage && ['booked', 'confirmed'].includes(a.status)">
                                    <Button size="sm" class="h-7 px-3 text-xs" @click="act(a, 'check-in')">وصل</Button>
                                    <Button size="sm" variant="outline" class="h-7 px-2.5 text-xs" @click="act(a, 'no-show')">مجاش</Button>
                                    <Button size="sm" variant="ghost" class="h-7 px-2 text-xs text-slate-500" @click="cancelling = a">إلغاء</Button>
                                </template>
                                <Button v-if="a.can_start" size="sm" class="h-7 px-3 text-xs" @click="act(a, 'start-visit')">ابدأ الكشف</Button>
                                <Link v-if="a.visit_id && canOpenVisit" :href="`/visits/${a.visit_id}`" class="text-xs font-medium text-teal-700 hover:underline">
                                    افتح الزيارة ←
                                </Link>
                            </div>
                        </div>
                    </div>
                </li>
            </ol>
        </section>
    </div>

    <ReasonDialog
        :open="!!cancelling"
        title="إلغاء الحجز"
        :description="cancelling ? `${cancelling.patient.name} الساعة ${cancelling.when.time}` : ''"
        confirm="الغي الحجز"
        :error="cancelError"
        :suggestions="['المريض اعتذر', 'ظرف طارئ', 'هيحجز ميعاد تاني']"
        @update:open="(v) => !v && (cancelling = null)"
        @submit="cancel"
    />
</template>
