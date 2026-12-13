<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import ReasonDialog from '@/components/ReasonDialog.vue';
import StatCard from '@/components/StatCard.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { count, money } from '@/lib/format';

type When = { date: string; time: string } | null;
type Row = {
    id: number; number: string; patient: { id: number; name: string; file_no: string } | null; branch: string; insurance: string | null;
    issued: When; due: When; total: number; insurance_share: number; patient_share: number; paid: number; remaining: number;
    status: string; status_label: string; overdue: boolean; days_overdue: number | null; cancelled_reason: string | null;
    can_collect: boolean; can_cancel: boolean;
};

const props = defineProps<{
    filter: string;
    filters: Record<string, string>;
    q: string;
    branchId: number | null;
    branches: { id: number; name: string }[];
    invoices: { data: Row[]; links: never[]; from: number | null; to: number | null; total: number };
    stats: { open: { count: number; amount: number }; overdue: { count: number; amount: number } };
    methods: Record<string, string>;
}>();

const q = ref(props.q);
const go = (extra: Record<string, unknown>) =>
    router.get('/invoices', { filter: props.filter, branch: props.branchId, q: q.value || null, ...extra }, { preserveState: false, preserveScroll: true });

const collecting = ref<Row | null>(null);
const pay = useForm({ amount: '' as string | number, method: 'cash' });
const openCollect = (r: Row) => {
    collecting.value = r;
    pay.reset();
    pay.clearErrors();
    pay.amount = r.remaining / 100;
    pay.method = r.insurance_share > 0 && r.paid >= r.patient_share ? 'insurance' : 'cash';
};
const submitPay = () => pay.post(`/invoices/${collecting.value!.id}/payments`, { preserveScroll: true, onSuccess: () => (collecting.value = null) });

const cancelling = ref<Row | null>(null);
const cancelError = ref<string>();
const cancel = (reason: string) =>
    router.post(`/invoices/${cancelling.value!.id}/cancel`, { reason }, {
        preserveScroll: true,
        onSuccess: () => (cancelling.value = null),
        onError: (e) => (cancelError.value = e.reason),
    });
</script>

<template>
    <Head title="الفواتير" />
    <PageHeader title="الفواتير والتحصيل" subtitle="الملغية مش بتتحسب في الإيراد. المتأخرة = مستحقة من أكتر من 30 يوم ولسه مش مدفوعة.">
        <div v-if="branches.length" class="flex rounded-lg border border-slate-200 bg-white p-0.5">
            <button :class="['rounded-md px-3 py-1.5 text-sm', !branchId ? 'bg-teal-700 text-white' : 'text-slate-600 hover:bg-slate-100']" @click="go({ branch: null })">الفرعين</button>
            <button
                v-for="b in branches"
                :key="b.id"
                :class="['rounded-md px-3 py-1.5 text-sm', b.id === branchId ? 'bg-teal-700 text-white' : 'text-slate-600 hover:bg-slate-100']"
                @click="go({ branch: b.id })"
            >
                {{ b.name }}
            </button>
        </div>
    </PageHeader>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="فواتير مش مدفوعة بالكامل" :value="count(stats.open.count)" />
        <StatCard label="الباقي عليها" :value="money(stats.open.amount)" />
        <StatCard label="فواتير متأخرة" :value="count(stats.overdue.count)" tone="text-rose-600" />
        <StatCard label="الباقي على المتأخرة" :value="money(stats.overdue.amount)" tone="text-rose-600" />
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1 rounded-lg border border-slate-200 bg-white p-0.5">
            <button
                v-for="(label, key) in filters"
                :key="key"
                :class="['rounded-md px-3 py-1.5 text-sm', key === filter ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100']"
                @click="go({ filter: key, page: null })"
            >
                {{ label }}
            </button>
        </div>
        <form class="relative w-72" @submit.prevent="go({ page: null })">
            <Search class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-slate-400" />
            <Input v-model="q" dir="auto" class="bg-white pr-9" placeholder="رقم فاتورة أو اسم مريض" />
        </form>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white">
        <table class="w-full min-w-[1000px] text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500">
                <tr>
                    <th class="px-4 py-2.5 text-right font-medium">الفاتورة</th>
                    <th class="px-4 py-2.5 text-right font-medium">المريض</th>
                    <th class="px-4 py-2.5 text-right font-medium">الفرع</th>
                    <th class="px-4 py-2.5 text-right font-medium">التاريخ</th>
                    <th class="px-4 py-2.5 text-right font-medium">الإجمالي</th>
                    <th class="px-4 py-2.5 text-right font-medium">التأمين</th>
                    <th class="px-4 py-2.5 text-right font-medium">اتدفع</th>
                    <th class="px-4 py-2.5 text-right font-medium">الباقي</th>
                    <th class="px-4 py-2.5 text-right font-medium">الحالة</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <tr v-for="r in invoices.data" :key="r.id" :class="r.status === 'cancelled' ? 'text-slate-400' : ''">
                    <td class="px-4 py-2.5 font-medium tabular-nums" dir="ltr" style="text-align: right">{{ r.number }}</td>
                    <td class="px-4 py-2.5">
                        <Link v-if="r.patient" :href="`/patients/${r.patient.id}`" class="font-medium hover:text-teal-700">{{ r.patient.name }}</Link>
                    </td>
                    <td class="px-4 py-2.5 whitespace-nowrap">{{ r.branch }}</td>
                    <td class="px-4 py-2.5 tabular-nums whitespace-nowrap">{{ r.issued?.date }}</td>
                    <td class="px-4 py-2.5 tabular-nums whitespace-nowrap">{{ money(r.total) }}</td>
                    <td class="px-4 py-2.5 whitespace-nowrap">
                        <template v-if="r.insurance_share">
                            <span class="tabular-nums">{{ money(r.insurance_share) }}</span>
                            <div class="max-w-[150px] truncate text-[11px] text-slate-400" :title="r.insurance ?? ''">{{ r.insurance }}</div>
                        </template>
                        <span v-else class="text-slate-300">—</span>
                    </td>
                    <td class="px-4 py-2.5 tabular-nums whitespace-nowrap">{{ money(r.paid) }}</td>
                    <td :class="['px-4 py-2.5 tabular-nums whitespace-nowrap', r.remaining ? 'font-semibold text-rose-600' : 'text-slate-300']">{{ money(r.remaining) }}</td>
                    <td class="px-4 py-2.5">
                        <div class="flex flex-col items-start gap-0.5">
                            <StatusBadge :status="r.overdue ? 'overdue' : r.status" :label="r.overdue ? `متأخرة ${r.days_overdue} يوم` : r.status_label" />
                            <span v-if="r.cancelled_reason" class="max-w-[160px] truncate text-[11px]" :title="r.cancelled_reason">{{ r.cancelled_reason }}</span>
                        </div>
                    </td>
                    <td class="px-4 py-2.5">
                        <div class="flex justify-end gap-1.5">
                            <Button v-if="r.can_collect" size="sm" class="h-7 px-3 text-xs" @click="openCollect(r)">حصّل</Button>
                            <Button v-if="r.can_cancel" size="sm" variant="ghost" class="h-7 px-2 text-xs text-slate-500 hover:text-rose-600" @click="cancelling = r; cancelError = undefined">إلغاء</Button>
                        </div>
                    </td>
                </tr>
                <tr v-if="!invoices.data.length">
                    <td colspan="10" class="px-4 py-12 text-center text-slate-400">مفيش فواتير هنا.</td>
                </tr>
            </tbody>
        </table>
        <Pagination :links="invoices.links" :from="invoices.from" :to="invoices.to" :total="invoices.total" />
    </div>

    <Dialog :open="!!collecting" @update:open="(v) => !v && (collecting = null)">
        <DialogContent dir="rtl" class="sm:max-w-md">
            <DialogHeader class="text-right sm:text-right">
                <DialogTitle>تحصيل <span dir="ltr">{{ collecting?.number }}</span></DialogTitle>
            </DialogHeader>
            <div v-if="collecting" class="grid gap-4">
                <div class="rounded-lg bg-slate-50 px-3 py-2 text-sm">
                    {{ collecting.patient?.name }} · الباقي <b class="tabular-nums">{{ money(collecting.remaining) }}</b>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-xs font-medium text-slate-600">المبلغ بالجنيه</label>
                    <Input v-model="pay.amount" type="number" step="0.01" min="0" dir="ltr" class="text-left tabular-nums" />
                    <InputError :message="pay.errors.amount" />
                </div>
                <div class="grid gap-1.5">
                    <label class="text-xs font-medium text-slate-600">طريقة الدفع</label>
                    <div class="grid grid-cols-4 gap-1.5">
                        <button
                            v-for="(label, key) in methods"
                            :key="key"
                            :class="['rounded-lg border py-2 text-sm', pay.method === key ? 'border-teal-600 bg-teal-50 text-teal-800' : 'border-slate-200 text-slate-600']"
                            @click="pay.method = String(key)"
                        >
                            {{ label }}
                        </button>
                    </div>
                </div>
            </div>
            <DialogFooter class="gap-2 sm:justify-start">
                <Button :disabled="pay.processing" @click="submitPay">سجّل التحصيل</Button>
                <Button variant="ghost" @click="collecting = null">رجوع</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <ReasonDialog
        :open="!!cancelling"
        title="إلغاء الفاتورة"
        :description="cancelling ? `${cancelling.number} · ${cancelling.patient?.name}. الإلغاء بيتسجل في سجل المراجعة.` : ''"
        confirm="الغي الفاتورة"
        :error="cancelError"
        :suggestions="['اتعملت بالغلط', 'تعديل الخدمات وإصدار فاتورة جديدة', 'المريض اتحول لفرع تاني']"
        @update:open="(v) => !v && (cancelling = null)"
        @submit="cancel"
    />
</template>
