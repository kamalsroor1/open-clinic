<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CalendarPlus, EyeOff, Lock, ShieldAlert } from '@lucide/vue';
import { ref } from 'vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { money } from '@/lib/format';

type When = { date: string; time: string; day: string } | null;
const props = defineProps<{
    patient: {
        id: number; file_no: string; name: string; gender: string; age: number; phone: string | null; phone_normalized: string | null;
        branch: string; insurance: string | null; guardian: { id: number; name: string } | null; deleted: boolean;
        birth_date: string; national_id: string | null; national_id_masked: boolean; notes: string | null; registered: When;
    };
    family: { id: number; name: string; file_no: string; age: number; relation: string; phone: string | null; branch: string }[];
    appointments: { id: number; when: When; status: string; status_label: string; doctor: string; specialty: string; branch: string; source: string; patient_note: string | null }[];
    visits: { id: number; when: When; reason: string; doctor: string; specialty: string; branch: string; walk_in: boolean; can_open: boolean; doctor_notes: string | null }[];
    invoices: { id: number; number: string; issued: When; total: number; insurance_share: number; paid: number; remaining: number; status: string; status_label: string; overdue: boolean; branch: string }[] | null;
    counts: { appointments: number; visits: number; no_show: number };
    canBook: boolean;
}>();

const tab = ref<'appointments' | 'visits' | 'invoices'>('appointments');
const notesHidden = props.visits.some((v) => v.doctor_notes === null);
</script>

<template>
    <Head :title="patient.name" />

    <div v-if="patient.deleted" class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
        الملف ده ممسوح (soft delete). بيظهر هنا بس علشان التاريخ.
    </div>

    <!-- header card -->
    <div class="mb-5 rounded-2xl border border-slate-200 bg-white p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-center gap-4">
                <div :class="['flex size-14 items-center justify-center rounded-2xl text-xl font-bold', patient.gender === 'f' ? 'bg-rose-50 text-rose-700' : 'bg-sky-50 text-sky-700']">
                    {{ patient.name.charAt(0) }}
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">{{ patient.name }}</h1>
                    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm text-slate-500">
                        <span dir="ltr" class="tabular-nums">{{ patient.file_no }}</span>
                        <span>{{ patient.gender === 'f' ? 'أنثى' : 'ذكر' }} · {{ patient.age }} سنة</span>
                        <span>{{ patient.branch }}</span>
                    </div>
                </div>
            </div>
            <Link v-if="canBook" :href="`/appointments/new?patient=${patient.id}`">
                <Button><CalendarPlus class="size-4" /> احجز ميعاد</Button>
            </Link>
        </div>

        <dl class="mt-6 grid grid-cols-2 gap-x-6 gap-y-4 border-t border-slate-100 pt-5 text-sm md:grid-cols-4">
            <div>
                <dt class="text-xs text-slate-500">التليفون (زي ما اتكتب)</dt>
                <dd class="mt-1 font-medium text-slate-800" dir="ltr" style="text-align: right">{{ patient.phone ?? '—' }}</dd>
                <dd v-if="patient.phone !== patient.phone_normalized" class="text-xs text-slate-400" dir="ltr" style="text-align: right">{{ patient.phone_normalized }}</dd>
            </div>
            <div>
                <dt class="flex items-center gap-1 text-xs text-slate-500">
                    الرقم القومي
                    <Lock v-if="patient.national_id_masked" class="size-3" />
                </dt>
                <dd class="mt-1 font-medium tabular-nums text-slate-800" dir="ltr" style="text-align: right">{{ patient.national_id ?? 'مش متسجل' }}</dd>
                <dd v-if="patient.national_id_masked && patient.national_id" class="text-xs text-slate-400">مخفي لدور الريسبشن</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">تاريخ الميلاد</dt>
                <dd class="mt-1 font-medium tabular-nums text-slate-800">{{ patient.birth_date }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">التأمين</dt>
                <dd class="mt-1 font-medium text-slate-800">{{ patient.insurance ?? 'مفيش' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">ولي الأمر</dt>
                <dd class="mt-1 font-medium">
                    <Link v-if="patient.guardian" :href="`/patients/${patient.guardian.id}`" class="text-teal-700 hover:underline">{{ patient.guardian.name }}</Link>
                    <span v-else class="text-slate-400">—</span>
                </dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">اتسجل</dt>
                <dd class="mt-1 font-medium tabular-nums text-slate-800">{{ patient.registered?.date ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">الزيارات / مجاش</dt>
                <dd class="mt-1 font-medium text-slate-800">{{ counts.visits }} زيارة · <span class="text-rose-600">{{ counts.no_show }} مجاش</span></dd>
            </div>
            <div v-if="patient.notes">
                <dt class="text-xs text-slate-500">ملاحظات</dt>
                <dd class="mt-1 font-medium text-slate-800">{{ patient.notes }}</dd>
            </div>
        </dl>
    </div>

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_320px]">
        <!-- tabs -->
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white">
            <div class="flex gap-1 border-b border-slate-100 px-3 pt-3">
                <button
                    v-for="t in [
                        { k: 'appointments', l: `الحجوزات (${counts.appointments})` },
                        { k: 'visits', l: `الزيارات (${counts.visits})` },
                        ...(invoices ? [{ k: 'invoices', l: `الفواتير (${invoices.length})` }] : []),
                    ]"
                    :key="t.k"
                    :class="['-mb-px border-b-2 px-3 pb-2.5 text-sm font-medium', tab === t.k ? 'border-teal-700 text-teal-800' : 'border-transparent text-slate-500 hover:text-slate-800']"
                    @click="tab = t.k as typeof tab"
                >
                    {{ t.l }}
                </button>
            </div>

            <table v-if="tab === 'appointments'" class="w-full text-sm">
                <thead class="text-xs text-slate-500">
                    <tr>
                        <th class="px-4 py-2.5 text-right font-medium">الميعاد</th>
                        <th class="px-4 py-2.5 text-right font-medium">الدكتور</th>
                        <th class="px-4 py-2.5 text-right font-medium">الفرع</th>
                        <th class="px-4 py-2.5 text-right font-medium">الحالة</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="a in appointments" :key="a.id">
                        <td class="px-4 py-2.5 whitespace-nowrap">
                            <span class="text-slate-500">{{ a.when?.day }}</span>&nbsp;<bdi class="tabular-nums">{{ a.when?.date }}</bdi>&nbsp;·&nbsp;<bdi class="font-semibold tabular-nums">{{ a.when?.time }}</bdi>
                            <div v-if="a.patient_note" class="mt-0.5 max-w-xs truncate text-xs text-amber-700" :title="a.patient_note">“{{ a.patient_note }}”</div>
                        </td>
                        <td class="px-4 py-2.5">{{ a.doctor }} <span class="text-xs text-slate-400">· {{ a.specialty }}</span></td>
                        <td class="px-4 py-2.5 text-slate-600">{{ a.branch }}</td>
                        <td class="px-4 py-2.5"><StatusBadge :status="a.status" :label="a.status_label" /></td>
                    </tr>
                    <tr v-if="!appointments.length"><td colspan="4" class="px-4 py-10 text-center text-slate-400">مفيش حجوزات</td></tr>
                </tbody>
            </table>

            <div v-else-if="tab === 'visits'">
                <div v-if="notesHidden" class="mx-4 mt-3 flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">
                    <EyeOff class="size-3.5" /> ملاحظات الدكتور مش ظاهرة لدورك.
                </div>
                <ul class="divide-y divide-slate-100">
                    <li v-for="v in visits" :key="v.id" class="flex items-start justify-between gap-4 px-4 py-3 text-sm">
                        <div class="min-w-0">
                            <div class="font-medium text-slate-800">
                                {{ v.reason }} <span v-if="v.walk_in" class="mr-1 rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-500">من غير ميعاد</span>
                            </div>
                            <div class="mt-0.5 text-xs text-slate-500">{{ v.doctor }} · {{ v.specialty }} · {{ v.branch }}</div>
                            <div v-if="v.doctor_notes" class="mt-1.5 rounded-md bg-teal-50/60 px-2 py-1 text-xs text-teal-900">{{ v.doctor_notes }}</div>
                        </div>
                        <div class="shrink-0 text-left text-xs text-slate-500">
                            <div class="tabular-nums">{{ v.when?.date }}</div>
                            <Link v-if="v.can_open" :href="`/visits/${v.id}`" class="font-medium text-teal-700 hover:underline">افتح ←</Link>
                        </div>
                    </li>
                    <li v-if="!visits.length" class="px-4 py-10 text-center text-sm text-slate-400">مفيش زيارات</li>
                </ul>
            </div>

            <table v-else-if="invoices" class="w-full text-sm">
                <thead class="text-xs text-slate-500">
                    <tr>
                        <th class="px-4 py-2.5 text-right font-medium">الفاتورة</th>
                        <th class="px-4 py-2.5 text-right font-medium">التاريخ</th>
                        <th class="px-4 py-2.5 text-right font-medium">الإجمالي</th>
                        <th class="px-4 py-2.5 text-right font-medium">الباقي</th>
                        <th class="px-4 py-2.5 text-right font-medium">الحالة</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="i in invoices" :key="i.id">
                        <td class="px-4 py-2.5 tabular-nums" dir="ltr" style="text-align: right">{{ i.number }}</td>
                        <td class="px-4 py-2.5 tabular-nums text-slate-600">{{ i.issued?.date }}</td>
                        <td class="px-4 py-2.5 tabular-nums">{{ money(i.total) }}</td>
                        <td :class="['px-4 py-2.5 tabular-nums', i.remaining ? 'font-semibold text-rose-600' : 'text-slate-400']">{{ money(i.remaining) }}</td>
                        <td class="px-4 py-2.5">
                            <StatusBadge :status="i.overdue ? 'overdue' : i.status" :label="i.overdue ? 'متأخرة' : i.status_label" />
                        </td>
                    </tr>
                    <tr v-if="!invoices.length"><td colspan="5" class="px-4 py-10 text-center text-slate-400">مفيش فواتير</td></tr>
                </tbody>
            </table>
        </div>

        <!-- family -->
        <aside class="rounded-2xl border border-slate-200 bg-white p-4">
            <h2 class="mb-1 font-semibold text-slate-900">العيلة واللي على نفس الرقم</h2>
            <p class="mb-3 text-xs text-slate-500">ولي الأمر، والإخوات، وأي حد متسجل بنفس التليفون.</p>
            <ul class="space-y-2">
                <li v-for="f in family" :key="f.id">
                    <Link :href="`/patients/${f.id}`" class="flex items-center justify-between gap-2 rounded-lg border border-slate-100 px-3 py-2 hover:border-teal-200 hover:bg-teal-50/40">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium text-slate-800">{{ f.name }}</div>
                            <div class="text-xs text-slate-500">{{ f.age }} سنة · <span dir="ltr">{{ f.file_no }}</span></div>
                        </div>
                        <span :class="['shrink-0 rounded px-1.5 py-0.5 text-[11px]', f.relation === 'على نفس الرقم' ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-600']">
                            {{ f.relation }}
                        </span>
                    </Link>
                </li>
                <li v-if="!family.length" class="rounded-lg bg-slate-50 px-3 py-4 text-center text-sm text-slate-400">مفيش حد تاني</li>
            </ul>
            <div v-if="family.some((f) => f.relation === 'على نفس الرقم')" class="mt-3 flex gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                <ShieldAlert class="mt-0.5 size-3.5 shrink-0" />
                فيه ناس مش من نفس العيلة على نفس الرقم. اتأكد قبل ما تبعت رسالة.
            </div>
        </aside>
    </div>
</template>
