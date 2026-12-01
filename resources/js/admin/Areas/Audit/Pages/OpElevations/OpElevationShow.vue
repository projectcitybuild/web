<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3'
import { Routes } from '../../../../Navigation/Routes'
import { format, timeAgo } from '../../../../Utilities/DateFormatter'
import Badge from '../../../../Components/Badge.vue'
import Card from '../../../../Components/ManageCard.vue'
import ListPage from '../../../../Components/ListPage.vue'
import LinkButton from '../../../../Components/LinkButton.vue'
import PageHeader from '../../../../Components/PageHeader.vue'

const props = defineProps<AdminSharedPageProps & AdminInertiaPageProps['audit/OpElevations/OpElevationShow']>()

function paginationLabel(label: string): string {
    return label.replace(/&laquo;|&raquo;/g, '').trim()
}

function outcomeVariant(outcome: string | null): 'success' | 'danger' | 'warning' | 'default' {
    switch (outcome) {
        case 'success':
            return 'success'
        case 'failure':
            return 'danger'
        case 'unknown':
            return 'warning'
        default:
            return 'default'
    }
}
</script>

<template>
    <Head :title="`OP Elevation #${props.elevation.id}`" />

    <div class="space-y-6">
        <PageHeader
            :title="`OP Elevation #${props.elevation.id}`"
            :description="`Review commands associated with ${props.elevation.player.alias ?? 'this player'}'s operator elevation.`"
        >
            <template #actions>
                <LinkButton :href="Routes.audit.opElevations.list" variant="outline">
                    Back to OP elevations
                </LinkButton>
            </template>
        </PageHeader>

        <Card padding="md">
            <dl class="grid gap-5 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="text-muted">Player</dt>
                    <dd class="mt-1 font-medium text-foreground">
                        <Link :href="Routes.manage.players.show(props.elevation.player.id)" class="underline underline-offset-4">
                            {{ props.elevation.player.alias ?? 'No alias' }}
                        </Link>
                    </dd>
                </div>
                <div>
                    <dt class="text-muted">Administrator</dt>
                    <dd class="mt-1 font-medium text-foreground">{{ props.elevation.grantor ?? 'Not recorded' }}</dd>
                </div>
                <div>
                    <dt class="text-muted">Reason</dt>
                    <dd class="mt-1 font-medium text-foreground">{{ props.elevation.reason }}</dd>
                </div>
                <div>
                    <dt class="text-muted">Granted</dt>
                    <dd class="mt-1 font-medium text-foreground">
                        <time :datetime="props.elevation.startedAt" :title="timeAgo(props.elevation.startedAt) ?? undefined">
                            {{ format(props.elevation.startedAt) }}
                        </time>
                    </dd>
                </div>
                <div>
                    <dt class="text-muted">{{ props.elevation.isActive ? 'Expires' : 'Ended' }}</dt>
                    <dd class="mt-1 font-medium text-foreground">
                        <time :datetime="props.elevation.endedAt" :title="timeAgo(props.elevation.endedAt) ?? undefined">
                            {{ format(props.elevation.endedAt) }}
                        </time>
                    </dd>
                </div>
                <div>
                    <dt class="text-muted">Status</dt>
                    <dd class="mt-1">
                        <Badge v-if="props.elevation.isActive" variant="danger" size="sm">Active</Badge>
                        <Badge v-else variant="default" size="sm">Ended</Badge>
                    </dd>
                </div>
            </dl>
        </Card>

        <ListPage
            :from="props.commands.from"
            :to="props.commands.to"
            :total="props.commands.total"
            count-label="command executions"
        >
            <p v-if="props.commands.data.length === 0" class="p-6 text-center text-sm text-muted">
                No command executions recorded.
            </p>

            <ol v-else aria-label="Command executions" class="space-y-0 p-4 sm:p-6">
                <li
                    v-for="item in props.commands.data"
                    :key="item.id"
                    class="relative pb-6 ps-7 last:pb-0 before:absolute before:start-[5px] before:top-3 before:bottom-0 before:w-px before:bg-border last:before:hidden"
                >
                    <span
                        aria-hidden="true"
                        class="absolute start-0 top-1.5 size-3 rounded-full border-2 border-primary bg-surface"
                    />
                    <article class="space-y-3">
                        <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                            <code class="font-medium text-foreground">{{ item.commandRoot }}</code>
                            <time
                                :datetime="item.createdAt"
                                :title="timeAgo(item.createdAt) ?? undefined"
                                class="text-xs text-muted"
                            >
                                {{ format(item.createdAt) }}
                            </time>
                        </div>

                        <div class="rounded-md bg-surface-muted p-3">
                            <code class="whitespace-pre-wrap break-words text-sm text-muted">
                                {{ item.commandInput ?? '—' }}
                            </code>
                        </div>

                        <dl class="flex flex-wrap gap-x-4 gap-y-2 text-sm">
                            <div class="flex gap-1.5">
                                <dt class="text-muted">Actor:</dt>
                                <dd class="text-foreground">{{ item.actorType }}</dd>
                            </div>
                            <div class="flex gap-1.5">
                                <dt class="text-muted">Was OP:</dt>
                                <dd class="text-foreground">{{ item.wasOp ? 'Yes' : 'No' }}</dd>
                            </div>
                            <div class="flex gap-1.5">
                                <dt class="text-muted">Outcome:</dt>
                                <dd>
                                    <Badge :variant="outcomeVariant(item.outcome)" size="sm">
                                        {{ item.outcome ? item.outcome.charAt(0).toUpperCase() + item.outcome.slice(1) : 'Not recorded' }}
                                    </Badge>
                                </dd>
                            </div>
                            <div
                                v-if="item.worldUuid !== null || (item.x !== null && item.y !== null && item.z !== null)"
                                class="flex gap-1.5"
                            >
                                <dt class="text-muted">Location:</dt>
                                <dd class="font-mono text-foreground">
                                    <span v-if="item.worldUuid !== null">{{ item.worldUuid }}: </span>
                                    <span v-if="item.x !== null && item.y !== null && item.z !== null">
                                        {{ item.x }}, {{ item.y }}, {{ item.z }}
                                    </span>
                                    <span v-if="item.pitch !== null && item.yaw !== null">
                                        (pitch {{ item.pitch }}, yaw {{ item.yaw }})
                                    </span>
                                </dd>
                            </div>
                        </dl>
                    </article>
                </li>
            </ol>

            <template #footer>
                <nav
                    v-if="props.commands.last_page > 1"
                    aria-label="Command execution pages"
                    class="flex flex-wrap items-center justify-end gap-1"
                >
                    <template v-for="(link, index) in props.commands.links" :key="`${index}-${link.label}`">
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
