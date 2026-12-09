<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import BusinessLinkController from '@/actions/App/Http/Controllers/BusinessLinkController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import type { LinkKind, Option } from '@/types';

/** Record a person, organization or address tied to the business, from a public record. */
const props = defineProps<{
    businessId: number;
    kinds: Option<LinkKind>[];
    states: Option[];
    defaultState: string;
}>();

const kind = ref<LinkKind>('person');
// vue-tsc 3.3 mangles `//` inside template attribute values (vuejs/language-tools#6322).
const urlPlaceholder = 'https://';
const rolePlaceholders: Record<LinkKind, string> = {
    person: 'e.g. Registered agent, President',
    organization: 'e.g. Parent company, Shares an officer',
    address: 'e.g. Mailing address, Warehouse',
};
</script>

<template>
    <Form
        v-bind="BusinessLinkController.store.form(props.businessId)"
        :options="{ preserveScroll: true }"
        reset-on-success
        class="grid gap-3 rounded-xl border p-4 sm:grid-cols-6"
        v-slot="{ errors, processing }"
    >
        <div class="grid gap-2 sm:col-span-2">
            <Label for="link-kind">What</Label>
            <NativeSelect id="link-kind" v-model="kind" name="kind">
                <option
                    v-for="option in props.kinds"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </NativeSelect>
        </div>

        <div v-if="kind !== 'address'" class="grid gap-2 sm:col-span-4">
            <Label for="link-name">Name</Label>
            <Input
                id="link-name"
                name="name"
                required
                autocomplete="off"
                placeholder="As the record spells it"
            />
            <InputError :message="errors.name" />
        </div>
        <template v-else>
            <div class="grid gap-2 sm:col-span-4">
                <Label for="link-street">Street address</Label>
                <Input
                    id="link-street"
                    name="street"
                    required
                    autocomplete="off"
                />
                <InputError :message="errors.street" />
            </div>
            <div class="grid gap-2 sm:col-span-3">
                <Label for="link-city">City</Label>
                <Input id="link-city" name="city" autocomplete="off" />
            </div>
            <div class="grid gap-2 sm:col-span-1">
                <Label for="link-state">State</Label>
                <NativeSelect
                    id="link-state"
                    name="state"
                    :default-value="props.defaultState"
                >
                    <option
                        v-for="state in props.states"
                        :key="state.value"
                        :value="state.value"
                    >
                        {{ state.value }}
                    </option>
                </NativeSelect>
            </div>
            <div class="grid gap-2 sm:col-span-2">
                <Label for="link-zip">ZIP code</Label>
                <Input
                    id="link-zip"
                    name="zip5"
                    inputmode="numeric"
                    maxlength="5"
                    autocomplete="off"
                />
                <InputError :message="errors.zip5" />
            </div>
        </template>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="link-role">Role</Label>
            <Input
                id="link-role"
                name="role"
                autocomplete="off"
                :placeholder="rolePlaceholders[kind]"
            />
        </div>
        <div class="grid gap-2 sm:col-span-4">
            <Label for="link-source">Public record</Label>
            <Input
                id="link-source"
                name="source_url"
                type="url"
                required
                :placeholder="urlPlaceholder"
            />
            <InputError :message="errors.source_url" />
        </div>
        <div class="grid gap-2 sm:col-span-6">
            <Label for="link-detail">What it shows</Label>
            <Input
                id="link-detail"
                name="detail"
                autocomplete="off"
                placeholder="Optional, e.g. listed as registered agent on the 2023 annual report"
            />
        </div>
        <div class="sm:col-span-6">
            <Button type="submit" variant="secondary" :disabled="processing">
                <Plus /> Record connection
            </Button>
        </div>
    </Form>
</template>
