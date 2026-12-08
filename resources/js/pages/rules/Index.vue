<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import SeverityBadge from '@/components/soc/SeverityBadge.vue';
import type { RuleSummary } from '@/types/soc';

const props = defineProps<{
    rules: RuleSummary[];
}>();

const pendingRuleIds = ref(new Set<number>());
const errorMessage = ref<string | null>(null);

const activeCount = computed(
    () => props.rules.filter((rule) => rule.is_active).length,
);

function toggleRule(rule: RuleSummary): void {
    if (pendingRuleIds.value.has(rule.id)) {
        return;
    }

    errorMessage.value = null;
    pendingRuleIds.value = new Set([...pendingRuleIds.value, rule.id]);

    router.patch(
        `/rules/${rule.id}`,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onError: () => {
                errorMessage.value = `Unable to update ${rule.rule_id}.`;
            },
            onFinish: () => {
                const next = new Set(pendingRuleIds.value);
                next.delete(rule.id);
                pendingRuleIds.value = next;
            },
        },
    );
}
</script>

<template>
    <div class="space-y-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h2 class="text-lg font-bold tracking-tight text-foreground">
                    Detection Rules
                </h2>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    {{ activeCount }} of {{ rules.length }} rules enabled for
                    correlation.
                </p>
            </div>
        </div>

        <p
            v-if="errorMessage"
            class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-4 py-2 text-xs text-rose-700 dark:text-rose-300"
            role="alert"
        >
            {{ errorMessage }}
        </p>

        <div
            class="overflow-hidden rounded-xl border border-border bg-card shadow-sm backdrop-blur-xs"
        >
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left">
                    <thead>
                        <tr
                            class="border-b border-border bg-muted/60 text-[11px] tracking-wider text-muted-foreground uppercase"
                        >
                            <th class="px-4 py-3 font-semibold">Rule ID</th>
                            <th class="px-4 py-3 font-semibold">Rule Name</th>
                            <th class="px-4 py-3 font-semibold">Severity</th>
                            <th class="px-4 py-3 font-semibold">Log Type</th>
                            <th class="px-4 py-3 font-semibold">
                                Threshold / Window
                            </th>
                            <th class="px-4 py-3 font-semibold">Status</th>
                            <th class="px-4 py-3 text-right font-semibold">
                                Actions
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border text-xs">
                        <tr v-if="rules.length === 0">
                            <td
                                colspan="7"
                                class="px-4 py-8 text-center text-muted-foreground"
                            >
                                No detection rules are seeded.
                            </td>
                        </tr>
                        <tr
                            v-for="rule in rules"
                            :key="rule.id"
                            class="transition-colors hover:bg-muted/50"
                        >
                            <td
                                class="px-4 py-3 font-mono font-semibold text-foreground"
                            >
                                {{ rule.rule_id }}
                            </td>
                            <td class="px-4 py-3 font-medium text-foreground">
                                {{ rule.name }}
                            </td>
                            <td class="px-4 py-3">
                                <SeverityBadge
                                    :severity="rule.severity"
                                    size="sm"
                                />
                            </td>
                            <td class="px-4 py-3 font-mono text-foreground">
                                {{ rule.log_type }}
                            </td>
                            <td
                                class="px-4 py-3 font-mono text-muted-foreground"
                            >
                                {{ rule.threshold }} events /
                                {{ rule.window_seconds }}s
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                    :class="
                                        rule.is_active
                                            ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/15 dark:text-emerald-300'
                                            : 'border-border bg-muted text-muted-foreground'
                                    "
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-full"
                                        :class="
                                            rule.is_active
                                                ? 'bg-emerald-400'
                                                : 'bg-neutral-500'
                                        "
                                    />
                                    {{ rule.is_active ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button
                                    type="button"
                                    class="rounded border border-border bg-background px-2.5 py-1 text-xs text-foreground transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-60"
                                    :disabled="pendingRuleIds.has(rule.id)"
                                    @click="toggleRule(rule)"
                                >
                                    {{
                                        pendingRuleIds.has(rule.id)
                                            ? 'Saving…'
                                            : rule.is_active
                                              ? 'Disable'
                                              : 'Enable'
                                    }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
