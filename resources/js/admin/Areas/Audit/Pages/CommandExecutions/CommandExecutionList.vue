<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, reactive, watch } from 'vue'
import Badge from '../../../../Components/Badge.vue'
import DataTable from '../../../../Components/DataTable.vue'
import ListPage from '../../../../Components/ListPage.vue'
import OutlinedButton from '../../../../Components/OutlinedButton.vue'
import PageHeader from '../../../../Components/PageHeader.vue'
import { useServerListSorting } from '../../../../Composables/useTableSorting'
import { format, timeAgo } from '../../../../Utilities/DateFormatter'

const props = defineProps<AdminSharedPageProps & AdminInertiaPageProps['audit/CommandExecutions/CommandExecutionList']>()
const filters = reactive({ ...props.filters })
const onSort = useServerListSorting(() => ({ sort: props.sort, direction: props.direction }))

const activeFilterCount = computed(() => [
    filters.search,
    filters.actor_type,
    filters.outcome,
].filter(Boolean).length)

watch(() => props.filters, (currentFilters) => {
    filters.search = currentFilters.search
    filters.actor_type = currentFilters.actor_type
    filters.outcome = currentFilters.outcome
}, { deep: true })

const fields = [
    { key: 'player', label: 'Player', sortable: false },
    { key: 'commandRoot', label: 'Command' },
    { key: 'commandInput', label: 'Input' },
    { key: 'coordinates', label: 'Coordinates', sortable: false },
    { key: 'worldUuid', label: 'World UUID', sortable: false },
    { key: 'actorType', label: 'Actor' },
    { key: 'wasOp', label: 'OP' },
    { key: 'outcome', label: 'Outcome' },
    { key: 'createdAt', label: 'When' },
]

const actorTypes = [
    { value: 'player', label: 'Player' },
    { value: 'console', label: 'Console' },
    { value: 'command_block', label: 'Command Block' },
    { value: 'rcon', label: 'RCON' },
    { value: 'unknown', label: 'Unknown' },
] as const

const outcomes = [
    { value: 'success', label: 'Success' },
    { value: 'failure', label: 'Failure' },
    { value: 'unknown', label: 'Unknown' },
] as const

function visitFilteredResults(): void {
    const query = Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== '')
    )

    if (props.sort && props.direction) {
        Object.assign(query, { sort: props.sort, direction: props.direction })
    }

    router.get(props.indexUrl, query, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    })
}

function clearFilters(): void {
    filters.search = ''
    filters.actor_type = ''
    filters.outcome = ''
    visitFilteredResults()
}

function paginationLabel(label: string): string {
    return label.replace(/&laquo;|&raquo;/g, '').trim()
}

function outcomeVariant(outcome: string | null): 'success' | 'danger' | 'default' {
    switch (outcome) {
        case 'success':
            return 'success'
        case 'failure':
            return 'danger'
        default:
            return 'default'
    }
}

function readableValue(value: string): string {
    return value
        .split('_')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ')
}
</script>

<template>
    <Head title="Command Usage" />

    <div class="space-y-6">
        <PageHeader
            title="Command Usage"
            description="Review commands executed by players and server operators."
        />

        <ListPage
            :from="executions.from"
            :to="executions.to"
            :total="executions.total"
            count-label="command executions"
            :filter-count="activeFilterCount"
        >
            <template #filters>
                <form class="space-y-4" @submit.prevent="visitFilteredResults">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <label for="command-search" class="flex flex-col gap-1.5 text-sm font-medium text-foreground">
                            Search
                            <input
                                id="command-search"
                                v-model.trim="filters.search"
                                type="search"
                                maxlength="255"
                                placeholder="Command or player"
                                class="min-h-10 w-full rounded-md border border-border-strong bg-surface px-3 text-sm text-foreground placeholder:text-muted focus:border-primary focus:ring-focus"
                            >
                        </label>

                        <label for="command-actor" class="flex flex-col gap-1.5 text-sm font-medium text-foreground">
                            Actor
                            <select
                                id="command-actor"
                                v-model="filters.actor_type"
                                class="min-h-10 w-full rounded-md border border-border-strong bg-surface px-3 text-sm text-foreground focus:border-primary focus:ring-focus"
                            >
                                <option value="">All actors</option>
                                <option v-for="actorType in actorTypes" :key="actorType.value" :value="actorType.value">
                                    {{ actorType.label }}
                                </option>
                            </select>
                        </label>

                        <label for="command-outcome" class="flex flex-col gap-1.5 text-sm font-medium text-foreground">
                            Outcome
                            <select
                                id="command-outcome"
                                v-model="filters.outcome"
                                class="min-h-10 w-full rounded-md border border-border-strong bg-surface px-3 text-sm text-foreground focus:border-primary focus:ring-focus"
                            >
                                <option value="">All outcomes</option>
                                <option v-for="outcome in outcomes" :key="outcome.value" :value="outcome.value">
                                    {{ outcome.label }}
                                </option>
                            </select>
                        </label>
                    </div>

                    <div class="flex flex-wrap justify-end gap-2">
                        <OutlinedButton variant="secondary" :disabled="activeFilterCount === 0" @click="clearFilters">
                            Clear filters
                        </OutlinedButton>
                        <OutlinedButton variant="secondary" type="submit">
                            Apply filters
                        </OutlinedButton>
                    </div>
                </form>
            </template>

            <DataTable
                :fields="fields"
                :rows="executions.data"
                :sort="props.sort"
                :direction="props.direction"
                :on-sort="onSort"
                empty-message="No command executions match these filters."
            >
                <template #player="{ item }">
                    <span class="font-medium text-foreground">{{ item.player ?? '—' }}</span>
                </template>
                <template #commandInput="{ item }">
                    <code class="whitespace-normal text-xs text-muted">{{ item.commandInput ?? item.commandRoot }}</code>
                </template>
                <template #coordinates="{ item }">
                    <div v-if="item.x !== null && item.y !== null && item.z !== null" class="flex flex-col gap-1">
                        <code class="text-xs text-muted">{{ item.x }}, {{ item.y }}, {{ item.z }}</code>
                        <span v-if="item.pitch !== null && item.yaw !== null" class="text-xs text-subtle">
                            Pitch {{ item.pitch }}, yaw {{ item.yaw }}
                        </span>
                    </div>
                    <span v-else class="text-muted">—</span>
                </template>
                <template #worldUuid="{ item }">
                    <code v-if="item.worldUuid" class="break-all whitespace-normal text-xs text-muted">
                        {{ item.worldUuid }}
                    </code>
                    <span v-else class="text-muted">—</span>
                </template>
                <template #actorType="{ item }">
                    {{ readableValue(item.actorType) }}
                </template>
                <template #wasOp="{ item }">
                    <Badge v-if="item.wasOp" variant="danger" size="sm">OP</Badge>
                    <span v-else class="text-muted">No</span>
                </template>
                <template #outcome="{ item }">
                    <Badge :variant="outcomeVariant(item.outcome)" size="sm">
                        {{ item.outcome ? readableValue(item.outcome) : 'Not recorded' }}
                    </Badge>
                </template>
                <template #createdAt="{ item }">
                    <time :datetime="item.createdAt" :title="format(item.createdAt) ?? undefined">
                        {{ timeAgo(item.createdAt) }}
                    </time>
                </template>
            </DataTable>

            <template #footer>
                <nav
                    v-if="executions.last_page > 1"
                    aria-label="Command execution pages"
                    class="flex flex-wrap items-center justify-end gap-1"
                >
                    <template v-for="(link, index) in executions.links" :key="`${index}-${link.label}`">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            :aria-current="link.active ? 'page' : undefined"
                            class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-md border px-3 text-sm transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-focus"
                            :class="link.active
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-surface text-foreground hover:bg-surface-hover'"
                        >
                            {{ paginationLabel(link.label) }}
                        </Link>
                        <span
                            v-else
                            aria-disabled="true"
                            class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-md border border-border bg-surface-muted px-3 text-sm text-subtle"
                        >
                            {{ paginationLabel(link.label) }}
                        </span>
                    </template>
                </nav>
            </template>
        </ListPage>
    </div>
</template>
