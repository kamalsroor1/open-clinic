<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarCheck, CalendarOff, Search, UserRound, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/format';

type Patient = { id: number; name: string; file_no: string; age: number; phone: string | null; branch: string; guardian: { name: string } | null; insurance: string | null };
type Slot = { time: string; starts_at: string; branch_id: number; branch: string; free: boolean; minutes: number };

const props = defineProps<{
    patient: Patient | null;
    results: Patient[];
    q: string;
    branchId: number;
    branches: { id: number; name: string }[];
    doctors: { id: number; name: string; specialty: string; fee: number; days: string[] }[];
    doctorId: number | null;
    date: string;
    dateLabel: string;
    days: { date: string; day: string; label: string; friday: boolean }[];
    slots: { closed: string | null; slots: Slot[] } | null;
    sources: Record<string, string>;
}>();

const q = ref(props.q);
const params = (extra: Record<string, unknown>) => ({
    patient: props.patient?.id,
    doctor: props.doctorId,
    date: props.date,
    branch: props.branchId,
    ...extra,
});
const nav = (extra: Record<string, unknown>) => router.get('/appointments/new', params(extra), { preserveScroll: true, preserveState: false });

const form = useForm({
    patient_id: props.patient?.id ?? null,
    doctor_id: props.doctorId,
    branch_id: props.branchId,
    starts_at: '' as string,
    source: 'reception',
    patient_note: '',
});
const picked = computed(() => props.slots?.slots.find((s) => s.starts_at === form.starts_at));
const freeCount = computed(() => props.slots?.slots.filter((s) => s.free).length ?? 0);
const submit = () => form.post('/appointments');
</script>

<template>
    <Head title="حجز جديد" />
    <PageHeader title="حجز جديد" subtitle="المريض ← الدكتور ← اليوم ← المواعيد الفاضية">
        <div v-if="branches.length" class="flex rounded-lg border border-slate-200 bg-white p-0.5">
            <button
                v-for="b in branches"
                :key="b.id"
                :class="['rounded-md px-3 py-1.5 text-sm', b.id === branchId ? 'bg-teal-700 text-white' : 'text-slate-600 hover:bg-slate-100']"
                @click="nav({ branch: b.id, doctor: null })"
            >
                {{ b.name }}
            </button>
        </div>
    </PageHeader>

    <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
        <div class="min-w-0 space-y-5">
            <!-- 1. patient -->
            <section class="rounded-2xl border border-slate-200 bg-white p-5">
                <h2 class="mb-3 flex items-center gap-2 font-semibold text-slate-900">
                    <span class="flex size-6 items-center justify-center rounded-full bg-teal-700 text-xs text-white">1</span> المريض
                </h2>
                <div v-if="patient" class="flex items-center justify-between rounded-xl border border-teal-200 bg-teal-50/50 px-4 py-3">
                    <div class="flex items-center gap-3">
                        <UserRound class="size-5 text-teal-700" />
                        <div>
                            <div class="font-semibold text-slate-900">{{ patient.name }}</div>
                            <div class="text-xs text-slate-500">
                                <span dir="ltr">{{ patient.file_no }}</span> · {{ patient.age }} سنة · <span dir="ltr">{{ patient.phone }}</span> · {{ patient.branch }}
                            </div>
                        </div>
                    </div>
                    <button class="rounded-md p-1.5 text-slate-400 hover:bg-white hover:text-slate-700" title="غيّر المريض" @click="nav({ patient: null })">
                        <X class="size-4" />
                    </button>
                </div>
                <template v-else>
                    <form class="flex gap-2" @submit.prevent="nav({ q, patient: null })">
                        <div class="relative flex-1">
                            <Search class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-slate-400" />
                            <Input v-model="q" dir="auto" class="pr-9" placeholder="اسم، تليفون، أو رقم ملف" />
                        </div>
                        <Button type="submit" variant="outline">دوّر</Button>
                    </form>
                    <ul v-if="results.length" class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200">
                        <li v-for="r in results" :key="r.id">
                            <button class="flex w-full items-center justify-between px-4 py-2.5 text-right hover:bg-slate-50" @click="nav({ patient: r.id, q: null })">
                                <span class="font-medium text-slate-800">{{ r.name }}</span>
                                <span class="text-xs text-slate-500"><span dir="ltr">{{ r.file_no }}</span> · {{ r.age }} سنة</span>
                            </button>
                        </li>
                    </ul>
                    <p v-else-if="q && props.q" class="mt-3 text-sm text-slate-400">مفيش نتايج.</p>
                </template>
                <InputError :message="form.errors.patient_id" />
            </section>

            <!-- 2. doctor -->
            <section class="rounded-2xl border border-slate-200 bg-white p-5">
                <h2 class="mb-3 flex items-center gap-2 font-semibold text-slate-900">
                    <span class="flex size-6 items-center justify-center rounded-full bg-teal-700 text-xs text-white">2</span> الدكتور
                </h2>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <button
                        v-for="d in doctors"
                        :key="d.id"
                        :class="['rounded-xl border px-4 py-3 text-right transition', d.id === doctorId ? 'border-teal-600 bg-teal-50 ring-1 ring-teal-600' : 'border-slate-200 hover:border-teal-300']"
                        @click="nav({ doctor: d.id })"
                    >
                        <div class="font-semibold text-slate-900">{{ d.name }}</div>
                        <div class="text-xs text-slate-500">{{ d.specialty }} · كشف {{ money(d.fee) }}</div>
                        <div class="mt-1 text-[11px] text-slate-400">{{ d.days.join('، ') }}</div>
                    </button>
                </div>
            </section>

            <!-- 3. day + 4. slots -->
            <section v-if="doctorId" class="rounded-2xl border border-slate-200 bg-white p-5">
                <h2 class="mb-3 flex items-center gap-2 font-semibold text-slate-900">
                    <span class="flex size-6 items-center justify-center rounded-full bg-teal-700 text-xs text-white">3</span> اليوم
                </h2>
                <div class="flex gap-2 overflow-x-auto pb-1">
                    <button
                        v-for="d in days"
                        :key="d.date"
                        :disabled="d.friday"
                        :class="[
                            'flex w-16 shrink-0 flex-col items-center rounded-xl border py-2 text-xs',
                            d.date === date ? 'border-teal-600 bg-teal-700 text-white' : 'border-slate-200 text-slate-600 hover:border-teal-300',
                            d.friday ? 'cursor-not-allowed opacity-40' : '',
                        ]"
                        @click="nav({ date: d.date })"
                    >
                        <span>{{ d.day }}</span>
                        <span class="mt-0.5 text-sm font-semibold tabular-nums">{{ d.label }}</span>
                    </button>
                </div>

                <h2 class="mt-6 mb-3 flex items-center gap-2 font-semibold text-slate-900">
                    <span class="flex size-6 items-center justify-center rounded-full bg-teal-700 text-xs text-white">4</span>
                    المواعيد الفاضية <span class="text-sm font-normal text-slate-500">· {{ dateLabel }}</span>
                    <span v-if="slots && !slots.closed" class="text-sm font-normal text-teal-700">({{ freeCount }} فاضي)</span>
                </h2>
                <div v-if="slots?.closed" class="flex items-center gap-2 rounded-xl border border-dashed border-slate-300 px-4 py-6 text-slate-600">
                    <CalendarOff class="size-5 text-slate-400" /> {{ slots.closed }}
                </div>
                <div v-else-if="slots" class="grid grid-cols-4 gap-2 sm:grid-cols-6 lg:grid-cols-8">
                    <button
                        v-for="s in slots.slots"
                        :key="s.starts_at"
                        :disabled="!s.free"
                        :class="[
                            'rounded-lg border py-2 text-sm font-medium tabular-nums transition',
                            s.starts_at === form.starts_at
                                ? 'border-teal-700 bg-teal-700 text-white'
                                : s.free
                                  ? 'border-slate-200 text-slate-700 hover:border-teal-400 hover:bg-teal-50'
                                  : 'cursor-not-allowed border-slate-100 bg-slate-50 text-slate-300 line-through',
                        ]"
                        @click="form.starts_at = s.starts_at; form.branch_id = s.branch_id"
                    >
                        {{ s.time }}
                    </button>
                </div>
                <InputError class="mt-2" :message="form.errors.starts_at" />
            </section>
        </div>

        <!-- summary -->
        <aside class="h-fit rounded-2xl border border-slate-200 bg-white p-5 xl:sticky xl:top-6">
            <h2 class="mb-4 flex items-center gap-2 font-semibold text-slate-900"><CalendarCheck class="size-5 text-teal-700" /> ملخص الحجز</h2>
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-slate-500">المريض</dt><dd class="text-left font-medium">{{ patient?.name ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">الدكتور</dt><dd class="text-left font-medium">{{ doctors.find((d) => d.id === doctorId)?.name ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">الميعاد</dt><dd class="text-left font-medium">{{ picked ? `${dateLabel} · ${picked.time}` : '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">الفرع</dt><dd class="text-left font-medium">{{ picked?.branch ?? '—' }}</dd></div>
            </dl>
            <div class="mt-5 grid gap-2">
                <label class="text-xs font-medium text-slate-600">الحجز جه منين</label>
                <div class="flex gap-1.5">
                    <button
                        v-for="(label, key) in sources"
                        :key="key"
                        :class="['flex-1 rounded-lg border py-1.5 text-xs', form.source === key ? 'border-teal-600 bg-teal-50 text-teal-800' : 'border-slate-200 text-slate-600']"
                        @click="form.source = String(key)"
                    >
                        {{ label }}
                    </button>
                </div>
                <label class="mt-2 text-xs font-medium text-slate-600">ملاحظة من المريض (اختياري)</label>
                <textarea v-model="form.patient_note" rows="2" class="rounded-md border border-input px-3 py-2 text-sm outline-none focus:border-ring" />
            </div>
            <Button class="mt-5 h-10 w-full" :disabled="!patient || !picked || form.processing" @click="submit">احجز</Button>
            <p v-if="!patient || !picked" class="mt-2 text-center text-xs text-slate-400">اختار المريض والميعاد الأول</p>
            <Link v-if="patient" :href="`/patients/${patient.id}`" class="mt-3 block text-center text-xs text-teal-700 hover:underline">ملف المريض</Link>
        </aside>
    </div>
</template>
