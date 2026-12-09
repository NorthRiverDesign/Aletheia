<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import type { Option } from '@/types';

/** A form field for a U.S. state, submitted as `state`; leaving it empty means national. */
const props = defineProps<{
    id: string;
    states: Option[];
    defaultValue?: string | null;
    /** What leaving it empty means here. */
    emptyLabel: string;
    hint?: string;
    error?: string;
}>();
</script>

<template>
    <div class="grid gap-2">
        <Label :for="props.id">State</Label>
        <NativeSelect
            :id="props.id"
            name="state"
            :default-value="props.defaultValue ?? ''"
            :aria-describedby="props.hint ? `${props.id}-hint` : undefined"
        >
            <option value="">{{ props.emptyLabel }}</option>
            <option
                v-for="state in props.states"
                :key="state.value"
                :value="state.value"
            >
                {{ state.label }}
            </option>
        </NativeSelect>
        <p
            v-if="props.hint"
            :id="`${props.id}-hint`"
            class="text-xs text-muted-foreground"
        >
            {{ props.hint }}
        </p>
        <InputError :message="props.error" />
    </div>
</template>
