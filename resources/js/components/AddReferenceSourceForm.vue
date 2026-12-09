<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import ReferenceSourceController from '@/actions/App/Http/Controllers/ReferenceSourceController';
import InputError from '@/components/InputError.vue';
import StateSelect from '@/components/StateSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Option } from '@/types';

/**
 * Without a targetId the link joins the catalog: national, or for one of `states` when chosen.
 */
const props = defineProps<{
    targetId?: number;
    states?: Option[];
}>();
// vue-tsc 3.3 mangles `//` inside template attribute values (vuejs/language-tools#6322).
const urlPlaceholder = 'https://';
</script>

<template>
    <Form
        v-bind="ReferenceSourceController.store.form()"
        :options="{ preserveScroll: true }"
        reset-on-success
        class="grid gap-3 sm:grid-cols-2"
        v-slot="{ errors, processing }"
    >
        <input
            v-if="props.targetId"
            type="hidden"
            name="target_id"
            :value="props.targetId"
        />
        <div class="grid gap-2">
            <Label for="reference-title">Name</Label>
            <Input
                id="reference-title"
                name="title"
                required
                placeholder="e.g. City checkbook"
            />
            <InputError :message="errors.title" />
        </div>
        <div class="grid gap-2">
            <Label for="reference-url">Link</Label>
            <Input
                id="reference-url"
                name="url"
                type="url"
                required
                :placeholder="urlPlaceholder"
            />
            <InputError :message="errors.url" />
        </div>
        <div class="grid gap-2 sm:col-span-2">
            <Label for="reference-description">What it holds</Label>
            <Input
                id="reference-description"
                name="description"
                placeholder="Optional, e.g. vendor payments since 2015"
            />
            <InputError :message="errors.description" />
        </div>
        <StateSelect
            v-if="!props.targetId && props.states"
            id="reference-state"
            :states="props.states"
            empty-label="Every state"
            hint="Choose a state for datasets that only cover it, such as a state's own records."
            :error="errors.state"
        />
        <div class="sm:col-span-2">
            <Button :disabled="processing" variant="outline">
                <Plus /> Add reference
            </Button>
        </div>
    </Form>
</template>
