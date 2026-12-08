<script setup lang="ts">
import { watch } from 'vue';
import {
    useIncidentStream,
    type AgentStep,
} from '@/composables/useIncidentStream';
import type { IncidentStatus } from '@/types/soc';
import AgentThoughtStep from './AgentThoughtStep.vue';

const props = withDefaults(
    defineProps<{
        incidentId: string;
        initialSteps?: AgentStep[];
        initialStatus?: IncidentStatus | null;
    }>(),
    {
        initialSteps: () => [],
        initialStatus: null,
    },
);

const emit = defineEmits<{
    statusChange: [status: IncidentStatus];
    stepsChange: [steps: AgentStep[]];
}>();

const { steps, status } = useIncidentStream(props.incidentId, {
    initialSteps: props.initialSteps,
    initialStatus:
        props.initialStatus ?? props.initialSteps.at(-1)?.status ?? null,
});

watch(status, (value) => {
    if (value) {
        emit('statusChange', value);
    }
});

watch(steps, (value) => {
    emit('stepsChange', value);
});
</script>

<template>
    <div class="space-y-2">
        <AgentThoughtStep
            v-for="(step, i) in steps"
            :key="step.step"
            :step="step"
            :index="i"
            :is-last="i === steps.length - 1"
        />
        <div
            v-if="status === 'ANALYZING'"
            class="animate-pulse text-emerald-400 motion-reduce:animate-none"
        >
            ● Agent thinking...
        </div>
    </div>
</template>
