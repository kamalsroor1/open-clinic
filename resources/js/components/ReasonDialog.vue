<script setup lang="ts">
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';

const props = defineProps<{
    open: boolean;
    title: string;
    description?: string;
    confirm: string;
    error?: string;
    processing?: boolean;
    suggestions?: string[];
}>();
const emit = defineEmits<{ 'update:open': [boolean]; submit: [string] }>();

const reason = ref('');
watch(
    () => props.open,
    (v) => {
        if (v) {
            reason.value = '';
        }
    },
);
</script>

<template>
    <Dialog :open="open" @update:open="(v) => emit('update:open', v)">
        <DialogContent dir="rtl" class="sm:max-w-md">
            <DialogHeader class="text-right sm:text-right">
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription v-if="description">{{ description }}</DialogDescription>
            </DialogHeader>
            <div class="grid gap-2">
                <div v-if="suggestions?.length" class="flex flex-wrap gap-1.5">
                    <button
                        v-for="s in suggestions"
                        :key="s"
                        type="button"
                        class="rounded-full border border-slate-200 px-2.5 py-1 text-xs text-slate-600 hover:border-teal-300 hover:bg-teal-50"
                        @click="reason = s"
                    >
                        {{ s }}
                    </button>
                </div>
                <textarea
                    v-model="reason"
                    rows="3"
                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    placeholder="اكتب السبب..."
                />
                <InputError :message="error" />
            </div>
            <DialogFooter class="gap-2 sm:justify-start">
                <Button variant="destructive" :disabled="processing || reason.trim().length < 3" @click="emit('submit', reason)">{{ confirm }}</Button>
                <Button variant="ghost" @click="emit('update:open', false)">رجوع</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
