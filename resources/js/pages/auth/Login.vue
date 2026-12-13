<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { LogIn } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

type DemoUser = { email: string; name: string; role: string; branch: string };

const props = defineProps<{
    status?: string;
    demoUsers: DemoUser[];
    demoPassword: string;
}>();

const page = usePage();
const form = useForm({ email: '', password: '', remember: true });

const submit = () => form.post('/login', { onFinish: () => form.reset('password') });

const loginAs = (u: DemoUser) => {
    form.email = u.email;
    form.password = props.demoPassword;
    submit();
};
</script>

<template>
    <Head title="الدخول" />

    <div class="w-full max-w-[880px] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:grid md:grid-cols-[1fr_1.1fr]">
        <!-- form -->
        <div class="p-8 md:p-10">
            <div class="mb-8 flex items-center gap-3">
                <AppLogoIcon class="size-11 text-teal-700" />
                <div>
                    <h1 class="text-xl font-bold text-slate-900">{{ page.props.name }}</h1>
                    <p class="text-sm text-slate-500">سيستم عيادة مفتوح المصدر</p>
                </div>
            </div>

            <h2 class="mb-1 text-lg font-semibold text-slate-900">أهلًا بيك</h2>
            <p class="mb-6 text-sm text-slate-500">ادخل بالإيميل والباسورد بتوعك.</p>

            <div v-if="status" class="mb-4 text-sm font-medium text-emerald-600">{{ status }}</div>

            <form class="grid gap-5" @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label for="email">الإيميل</Label>
                    <Input id="email" v-model="form.email" type="email" dir="ltr" class="text-left" required autocomplete="email" placeholder="name@demo.test" />
                    <InputError :message="form.errors.email" />
                </div>
                <div class="grid gap-2">
                    <Label for="password">الباسورد</Label>
                    <Input id="password" v-model="form.password" type="password" dir="ltr" class="text-left" required autocomplete="current-password" />
                    <InputError :message="form.errors.password" />
                </div>
                <Button type="submit" class="mt-1 h-10 w-full" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    دخول
                </Button>
            </form>

            <p class="mt-8 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                داتا وهمية بالكامل، ومش للاستخدام الطبي.
            </p>
        </div>

        <!-- demo users -->
        <div class="border-t border-slate-200 bg-slate-50 p-8 md:border-t-0 md:border-r md:p-10">
            <h2 class="mb-1 text-base font-semibold text-slate-900">ادخل كـ...</h2>
            <p class="mb-5 text-sm text-slate-500">
                يوزرز الديمو، كلهم بباسورد واحد:
                <code dir="ltr" class="rounded bg-white px-1.5 py-0.5 text-xs text-slate-700 ring-1 ring-slate-200">{{ demoPassword }}</code>
            </p>

            <div class="grid gap-2">
                <button
                    v-for="u in demoUsers"
                    :key="u.email"
                    type="button"
                    :disabled="form.processing"
                    class="group flex items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-right transition hover:border-teal-300 hover:bg-teal-50/40 disabled:opacity-60"
                    @click="loginAs(u)"
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-semibold text-slate-900">{{ u.role }}</span>
                            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-500">{{ u.branch }}</span>
                        </div>
                        <div class="mt-0.5 truncate text-xs text-slate-500">
                            {{ u.name }} · <span dir="ltr">{{ u.email }}</span>
                        </div>
                    </div>
                    <LogIn class="size-4 shrink-0 rotate-180 text-slate-300 group-hover:text-teal-700" />
                </button>
            </div>
        </div>
    </div>
</template>
