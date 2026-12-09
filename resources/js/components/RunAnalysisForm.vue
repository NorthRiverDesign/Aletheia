<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Sparkles } from '@lucide/vue';
import { computed } from 'vue';
import AnalysisController from '@/actions/App/Http/Controllers/AnalysisController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import type { PickerOption } from '@/types';

/**
 * Pass a fixed vectorId or targetId to pin one side of the pairing; the other
 * side is picked from the options, which arrive sorted by community votes.
 * `stay` returns to the current page after queueing; `compact` stacks the
 * fields for narrow panels.
 */
const props = defineProps<{
    vectors?: PickerOption[];
    targets?: PickerOption[];
    vectorId?: number;
    targetId?: number;
    /** The pinned target's state, so vectors meant for other states are left out. */
    targetState?: string | null;
    stay?: boolean;
    compact?: boolean;
}>();

// Only a pinned target narrows the vectors. Narrowing as a target is picked would drop a vector
// already chosen and quietly run them all; the server explains a mismatched pair instead.
const vectorChoices = computed(() =>
    (props.vectors ?? []).filter(
        (vector) =>
            !props.targetId ||
            vector.state === null ||
            vector.state === (props.targetState ?? null),
    ),
);
</script>

<template>
    <Form
        v-bind="AnalysisController.store.form()"
        :class="
            props.compact
                ? 'flex flex-col gap-3'
                : 'flex flex-col gap-4 sm:flex-row sm:items-end'
        "
        :options="props.stay ? { preserveScroll: true } : {}"
        v-slot="{ errors, processing }"
    >
        <input v-if="props.stay" type="hidden" name="stay" value="1" />
        <input
            v-if="props.targetId"
            type="hidden"
            name="target_id"
            :value="props.targetId"
        />
        <div v-else class="grid flex-1 gap-2">
            <Label for="analysis-target">Target</Label>
            <NativeSelect
                id="analysis-target"
                name="target_id"
                default-value=""
                required
            >
                <option value="" disabled>Choose a target…</option>
                <option
                    v-for="target in props.targets ?? []"
                    :key="target.id"
                    :value="target.id"
                >
                    {{ target.label }} ({{ target.votes_count }} votes)
                </option>
            </NativeSelect>
            <InputError :message="errors.target_id" />
        </div>

        <input
            v-if="props.vectorId"
            type="hidden"
            name="vector_id"
            :value="props.vectorId"
        />
        <div v-else class="grid flex-1 gap-2">
            <Label for="analysis-vector">Vector</Label>
            <NativeSelect
                id="analysis-vector"
                name="vector_id"
                default-value=""
            >
                <option value="">All active vectors</option>
                <option
                    v-for="vector in vectorChoices"
                    :key="vector.id"
                    :value="vector.id"
                >
                    {{ vector.label }} ({{ vector.votes_count }} votes)
                </option>
            </NativeSelect>
            <InputError :message="errors.vector_id" />
        </div>

        <InputError v-if="props.targetId" :message="errors.target_id" />
        <InputError v-if="props.vectorId" :message="errors.vector_id" />

        <Button :disabled="processing">
            <Sparkles />
            Run analysis
        </Button>
    </Form>
</template>
