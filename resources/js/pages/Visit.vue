<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { FileText, Minus, Plus, ReceiptText, Stethoscope } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { money } from '@/lib/format';

type When = { date: string; time: string; day: string } | null;
const props = defineProps<{
    visit: { id: number; when: When; reason: string | null; doctor: string; specialty: string; branch: string; walk_in: boolean; doctor_notes: string | null; appointment: { when: When; patient_note: string | null; source: string } | null };
    patient: { id: number; name: string; file_no: string; age: number; gender: string; phone: string | null; insurance: string | null; national_id: string | null; notes: string | null };
    history: { id: number; when: When; reason: string; doctor: string; specialty: string; doctor_notes: string | null }[];
    services: { id: number; name: string; price: number | null; mine: boolean }[];
    invoice: { id: number; number: string; status_label: string; items: { name: string; qty: number; unit_price: number | null }[]; total: number | null; insurance_share: number | null; patient_share: number | null } | null;
    can: { edit: boolean; invoice: boolean; money: boolean };
}>();

const notes = useForm({ reason: props.visit.reason ?? '', doctor_notes: props.visit.doctor_notes ?? '' });
const saveNotes = () => notes.put(`/visits/${props.visit.id}`, { preserveScroll: true });

const inv = useForm<{ items: { service_id: number; qty: number }[] }>({ items: [] });
const qty = (id: number) => inv.items.find((i) => i.service_id === id)?.qty ?? 0;
const bump = (id: number, d: number) => {
    const it = inv.items.find((i) => i.service_id === id);
    if (it) {
        it.qty += d;
        if (it.qty <= 0) inv.items = inv.items.filter((i) => i.service_id !== id);
    } else if (d > 0) {
        inv.items.push({ service_id: id, qty: 1 });
    }
};
const total = computed(() => inv.items.reduce((s, i) => s + (props.services.find((x) => x.id === i.service_id)?.price ?? 0) * i.qty, 0));
const makeInvoice = () => inv.post(`/visits/${props.visit.id}/invoice`, { preserveScroll: true });
</script>

<template>
    <Head title="الزيارة" />

    <div class="mb-5 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="text-sm text-slate-500">زيارة · {{ visit.when?.day }} {{ visit.when?.date }} · <span class="tabular-nums">{{ visit.when?.time }}</span></div>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">
                <Link :href="`/patients/${patient.id}`" class="hover:text-teal-700">{{ patient.name }}</Link>
            </h1>
            <div class="mt-1 text-sm text-slate-500">
                <span dir="ltr">{{ patient.file_no }}</span> · {{ patient.age }} سنة · {{ patient.insurance ?? 'من غير تأمين' }}
            </div>
        </div>
        <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm">
            <Stethoscope class="size-4 text-teal-700" />
            <span class="font-medium">{{ visit.doctor }}</span>
            <span class="text-slate-400">· {{ visit.specialty }} · {{ visit.branch }}</span>
        </div>
    </div>

    <div v-if="visit.appointment?.patient_note" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-900">
        ملاحظة المريض وقت الحجز: «{{ visit.appointment.patient_note }}»
    </div>

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
        <div class="space-y-5">
            <!-- reason + notes -->
            <section class="rounded-2xl border border-slate-200 bg-white p-5">
                <h2 class="mb-4 flex items-center gap-2 font-semibold text-slate-900"><FileText class="size-5 text-teal-700" /> السبب وملاحظات الدكتور</h2>
                <label class="text-xs font-medium text-slate-600">سبب الزيارة</label>
                <input v-model="notes.reason" :disabled="!can.edit" class="mt-1 mb-4 h-10 w-full rounded-md border border-input px-3 text-sm outline-none focus:border-ring disabled:bg-slate-50" />
                <label class="text-xs font-medium text-slate-600">ملاحظات الدكتور (إدارية بس في الديمو)</label>
                <textarea
                    v-model="notes.doctor_notes"
                    :disabled="!can.edit"
                    rows="5"
                    class="mt-1 w-full rounded-md border border-input px-3 py-2 text-sm leading-relaxed outline-none focus:border-ring disabled:bg-slate-50"
                    placeholder="مثلًا: متابعة بعد أسبوعين"
                />
                <InputError :message="notes.errors.doctor_notes" />
                <div v-if="can.edit" class="mt-3 flex justify-end">
                    <Button :disabled="notes.processing || !notes.isDirty" @click="saveNotes">احفظ الملاحظات</Button>
                </div>
                <p v-else class="mt-2 text-xs text-slate-400">الملاحظات بيكتبها دكتور الزيارة بس.</p>
            </section>

            <!-- history -->
            <section class="rounded-2xl border border-slate-200 bg-white p-5">
                <h2 class="mb-3 font-semibold text-slate-900">زيارات قبل كده</h2>
                <ul class="divide-y divide-slate-100 text-sm">
                    <li v-for="h in history" :key="h.id" class="flex justify-between gap-4 py-2.5">
                        <div>
                            <div class="font-medium text-slate-800">{{ h.reason }}</div>
                            <div class="text-xs text-slate-500">{{ h.doctor }} · {{ h.specialty }}</div>
                            <div v-if="h.doctor_notes" class="mt-1 text-xs text-teal-800">{{ h.doctor_notes }}</div>
                        </div>
                        <span class="shrink-0 text-xs text-slate-500 tabular-nums">{{ h.when?.date }}</span>
                    </li>
                    <li v-if="!history.length" class="py-6 text-center text-slate-400">أول زيارة ليه</li>
                </ul>
            </section>
        </div>

        <!-- services + invoice -->
        <aside class="h-fit space-y-5">
            <section v-if="invoice" class="rounded-2xl border border-emerald-200 bg-white p-5">
                <h2 class="mb-3 flex items-center gap-2 font-semibold text-slate-900">
                    <ReceiptText class="size-5 text-emerald-700" /> الفاتورة <span dir="ltr" class="text-sm font-normal text-slate-500">{{ invoice.number }}</span>
                </h2>
                <ul class="space-y-1.5 text-sm">
                    <li v-for="(it, i) in invoice.items" :key="i" class="flex justify-between">
                        <span>{{ it.name }} <span v-if="it.qty > 1" class="text-slate-400">×{{ it.qty }}</span></span>
                        <span v-if="can.money" class="tabular-nums">{{ money((it.unit_price ?? 0) * it.qty) }}</span>
                    </li>
                </ul>
                <dl v-if="can.money" class="mt-3 space-y-1 border-t border-slate-100 pt-3 text-sm">
                    <div class="flex justify-between font-semibold"><dt>الإجمالي</dt><dd class="tabular-nums">{{ money(invoice.total) }}</dd></div>
                    <div class="flex justify-between text-slate-500"><dt>على التأمين</dt><dd class="tabular-nums">{{ money(invoice.insurance_share) }}</dd></div>
                    <div class="flex justify-between text-slate-500"><dt>على المريض</dt><dd class="tabular-nums">{{ money(invoice.patient_share) }}</dd></div>
                </dl>
                <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">الحالة: {{ invoice.status_label }}. التحصيل من شاشة الفواتير.</p>
            </section>

            <section v-else class="rounded-2xl border border-slate-200 bg-white p-5">
                <h2 class="mb-3 font-semibold text-slate-900">الخدمات</h2>
                <ul class="divide-y divide-slate-100">
                    <li v-for="s in services" :key="s.id" :class="['flex items-center justify-between gap-2 py-2 text-sm', s.mine ? '' : 'opacity-60']">
                        <div>
                            <div class="font-medium text-slate-800">{{ s.name }}</div>
                            <div v-if="s.price !== null" class="text-xs text-slate-500 tabular-nums">{{ money(s.price) }}</div>
                        </div>
                        <div class="flex items-center gap-1">
                            <button class="rounded-md border border-slate-200 p-1 text-slate-500 hover:bg-slate-50 disabled:opacity-30" :disabled="!qty(s.id) || !can.invoice" @click="bump(s.id, -1)">
                                <Minus class="size-3.5" />
                            </button>
                            <span class="w-6 text-center tabular-nums">{{ qty(s.id) }}</span>
                            <button class="rounded-md border border-slate-200 p-1 text-slate-500 hover:bg-slate-50 disabled:opacity-30" :disabled="!can.invoice" @click="bump(s.id, 1)">
                                <Plus class="size-3.5" />
                            </button>
                        </div>
                    </li>
                </ul>
                <div v-if="can.money && inv.items.length" class="mt-3 flex justify-between border-t border-slate-100 pt-3 text-sm font-semibold">
                    <span>الإجمالي قبل التأمين</span><span class="tabular-nums">{{ money(total) }}</span>
                </div>
                <InputError class="mt-2" :message="inv.errors.items" />
                <Button class="mt-4 h-10 w-full" :disabled="!can.invoice || !inv.items.length || inv.processing" @click="makeInvoice">
                    <ReceiptText class="size-4" /> اعمل فاتورة
                </Button>
                <p v-if="!can.money" class="mt-2 text-center text-xs text-slate-400">الأسعار والتحصيل عند الريسبشن والمحاسب.</p>
            </section>
        </aside>
    </div>
</template>
