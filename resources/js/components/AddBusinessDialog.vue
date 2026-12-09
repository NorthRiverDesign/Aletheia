<script setup lang="ts">
import { Form, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import BusinessController from '@/actions/App/Http/Controllers/BusinessController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { Option } from '@/types';

/** Add a business by name and address. Admins can start a deep dive at the same time. */
const props = defineProps<{
    states: Option[];
    /** Admins' additions can start AI research right away. */
    canResearch: boolean;
}>();

const open = ref(false);
const home = usePage().props.home;
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button><Plus /> Add a business</Button>
        </DialogTrigger>
        <DialogContent class="sm:max-w-lg">
            <Form
                v-bind="BusinessController.store.form()"
                class="space-y-6"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogHeader class="space-y-3">
                    <DialogTitle>Add a business</DialogTitle>
                    <DialogDescription>
                        A business you think deserves a look. It goes on the map
                        from its address, and connects to others through the
                        people, organizations and addresses recorded for it.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-4 sm:grid-cols-6">
                    <div class="grid gap-2 sm:col-span-6">
                        <Label for="business-name">Name</Label>
                        <Input
                            id="business-name"
                            name="name"
                            required
                            autocomplete="off"
                            placeholder="As it appears on public records"
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <div class="grid gap-2 sm:col-span-6">
                        <Label for="business-address">Street address</Label>
                        <Input
                            id="business-address"
                            name="address"
                            required
                            autocomplete="off"
                            placeholder="e.g. 500 Griswold St Ste 200"
                        />
                        <InputError :message="errors.address" />
                    </div>
                    <div class="grid gap-2 sm:col-span-3">
                        <Label for="business-city">City</Label>
                        <Input
                            id="business-city"
                            name="city"
                            autocomplete="off"
                        />
                        <InputError :message="errors.city" />
                    </div>
                    <div class="grid gap-2 sm:col-span-1">
                        <Label for="business-state">State</Label>
                        <NativeSelect
                            id="business-state"
                            name="state"
                            :default-value="home.state"
                            required
                        >
                            <option
                                v-for="state in props.states"
                                :key="state.value"
                                :value="state.value"
                            >
                                {{ state.value }}
                            </option>
                        </NativeSelect>
                        <InputError :message="errors.state" />
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="business-zip">ZIP code</Label>
                        <Input
                            id="business-zip"
                            name="zip5"
                            inputmode="numeric"
                            maxlength="5"
                            autocomplete="off"
                        />
                        <InputError :message="errors.zip5" />
                    </div>
                    <div class="grid gap-2 sm:col-span-6">
                        <Label for="business-notes">Why look here</Label>
                        <Textarea
                            id="business-notes"
                            name="notes"
                            rows="3"
                            placeholder="Optional. A tip, a news report, a contract that seemed off."
                        />
                        <InputError :message="errors.notes" />
                    </div>
                    <label
                        v-if="props.canResearch"
                        class="flex items-start gap-2 text-sm sm:col-span-6"
                    >
                        <input type="hidden" name="deep_dive" value="0" />
                        <input
                            type="checkbox"
                            name="deep_dive"
                            value="1"
                            class="mt-0.5 size-4 accent-primary"
                        />
                        <span>
                            Start a deep dive
                            <span class="block text-muted-foreground"
                                >AI research into who is behind it and what it
                                is tied to. Uses paid inference.</span
                            >
                        </span>
                    </label>
                </div>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        {{ processing ? 'Adding…' : 'Add business' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
