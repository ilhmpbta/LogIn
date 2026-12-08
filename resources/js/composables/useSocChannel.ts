import type Echo from 'laravel-echo';
import { computed, onUnmounted, ref, watch, type Ref } from 'vue';
import { useAttackSimulation } from '@/composables/useAttackSimulation';
import { demoMode } from '@/composables/useDemoMode';
import { useEcho } from '@/composables/useEcho';
import type { IncidentTriggeredData, NormalizedLog } from '@/types/soc';

type EchoInstance = Echo<'reverb'>;

/** Payload dari backend — dibungkus .listen('.LogIngested') jadi class event. */
interface LogIngestedPayload {
    log: NormalizedLog;
}

export interface UseSocChannelOptions {
    maxLogs?: number;
    maxIncidents?: number;
    initialLogs?: NormalizedLog[];
    initialIncidents?: IncidentTriggeredData[];
}

export interface UseSocChannelReturn {
    logs: Ref<NormalizedLog[]>;
    incidents: Ref<IncidentTriggeredData[]>;
    isConnected: Ref<boolean>;
    paused: Ref<boolean>;
    togglePause: () => void;
    clearLogs: () => void;
}

const logs = ref<NormalizedLog[]>([]);
const incidents = ref<IncidentTriggeredData[]>([]);
const paused = ref(false);

const mergeLogs = (
    persisted: NormalizedLog[],
    current: NormalizedLog[],
    maxEntries: number,
): NormalizedLog[] => {
    const merged = new Map<string, NormalizedLog>();
    for (const log of [...persisted, ...current]) {
        merged.set(log.id, log);
    }

    return [...merged.values()]
        .sort((a, b) => a.timestamp.localeCompare(b.timestamp))
        .slice(-maxEntries);
};

const mergeIncidents = (
    persisted: IncidentTriggeredData[],
    current: IncidentTriggeredData[],
    maxEntries: number,
): IncidentTriggeredData[] => {
    const merged = new Map<string, IncidentTriggeredData>();
    for (const incident of [...persisted, ...current]) {
        // Live updates are more recent when the same incident arrives twice.
        merged.set(incident.incident_id, incident);
    }

    return [...merged.values()]
        .sort((a, b) => b.first_seen.localeCompare(a.first_seen))
        .slice(0, maxEntries);
};

export function useSocChannel(
    options: UseSocChannelOptions = {},
): UseSocChannelReturn {
    const maxLogs = options.maxLogs ?? 5_000;
    const maxIncidents = options.maxIncidents ?? 100;
    const initialLogs = options.initialLogs ?? [];
    const initialIncidents = options.initialIncidents ?? [];

    if (
        !demoMode.value &&
        (initialLogs.length > 0 || initialIncidents.length > 0)
    ) {
        logs.value = mergeLogs(initialLogs, logs.value, maxLogs);
        incidents.value = mergeIncidents(
            initialIncidents,
            incidents.value,
            maxIncidents,
        );
    }

    const { echo, isConnected: echoIsConnected } = useEcho();
    const simulation = useAttackSimulation();

    const isConnected = computed(() =>
        demoMode.value ? simulation.isRunning.value : echoIsConnected.value,
    );

    let echoSubscribed = false;
    let unsubSimLog: (() => void) | null = null;
    let unsubSimIncident: (() => void) | null = null;

    const cleanupEcho = (): void => {
        if (echo.value && echoSubscribed) {
            echo.value.leave('soc-logs');
            echo.value.leave('soc-incidents');
            echoSubscribed = false;
        }
    };

    const cleanupSim = (): void => {
        if (unsubSimLog) {
            unsubSimLog();
            unsubSimLog = null;
        }
        if (unsubSimIncident) {
            unsubSimIncident();
            unsubSimIncident = null;
        }
    };

    const subscribeEcho = (instance: EchoInstance): void => {
        if (echoSubscribed) return;
        echoSubscribed = true;

        instance
            .channel('soc-logs')
            .listen('.LogIngested', (payload: LogIngestedPayload) => {
                if (paused.value) return;

                logs.value = mergeLogs([payload.log], logs.value, maxLogs);
            });

        // Public channel: soc-incidents
        instance
            .channel('soc-incidents')
            .listen('.IncidentTriggered', (payload: IncidentTriggeredData) => {
                incidents.value = mergeIncidents(
                    [payload],
                    incidents.value,
                    maxIncidents,
                );
            });
    };

    const subscribeSim = (): void => {
        if (unsubSimLog || unsubSimIncident) return;

        simulation.start();

        unsubSimLog = simulation.onLog((log: NormalizedLog) => {
            if (paused.value) return;

            logs.value = mergeLogs([log], logs.value, maxLogs);
        });

        unsubSimIncident = simulation.onIncident(
            (incident: IncidentTriggeredData) => {
                incidents.value = mergeIncidents(
                    [incident],
                    incidents.value,
                    maxIncidents,
                );
            },
        );
    };

    watch(
        [demoMode, echo],
        ([isDemo, echoInstance]) => {
            if (isDemo) {
                cleanupEcho();
                subscribeSim();
            } else {
                cleanupSim();
                simulation.stop();
                if (echoInstance) {
                    subscribeEcho(echoInstance);
                }
            }
        },
        { immediate: true },
    );

    onUnmounted(() => {
        cleanupEcho();
        cleanupSim();
    });

    return {
        logs,
        incidents,
        isConnected,
        paused,
        togglePause: () => {
            paused.value = !paused.value;
        },
        clearLogs: () => {
            logs.value = [];
        },
    };
}
