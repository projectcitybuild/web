<script setup lang="ts">
import { Routes } from '../../../../Navigation/Routes'
import { Head, Link, router } from '@inertiajs/vue3'
import Card from '../../../../Components/ManageCard.vue'
import MinecraftAvatar from '../../../../Components/MinecraftAvatar.vue'
import { format, formatDuration, timeAgo } from '../../../../Utilities/DateFormatter'
import SuccessAlert from '../../../../Components/SuccessAlert.vue'
import { computed, ref } from 'vue'
import Spinner from '../../../../Components/Spinner.vue'
import OutlinedButton from '../../../../Components/OutlinedButton.vue'
import Pill from '../../../../Components/Pill.vue'
import SvgIcon from '../../../../Components/SvgIcon.vue'
import ErrorAlert from '../../../../Components/ErrorAlert.vue'
import axios from 'axios'
import { Icons } from '../../../../Components/SvgIcon.vue'
import usePermissions from '../../../../Composables/usePermissions'
import PageHeader from '../../../../Components/PageHeader.vue'
import LinkButton from '../../../../Components/LinkButton.vue'
import CopyIconButton from '../../../../Components/CopyIconButton.vue'
import { formatLocationCoordinates } from '../../../../Utilities/LocationCoordinates'
import Tabs from '../../../../Components/Tabs.vue'
import TabPanel from '../../../../Components/TabPanel.vue'
import PlayerInfractionsTab from './Partials/PlayerInfractionsTab.vue'
import PlayerCreatedTab from './Partials/PlayerCreatedTab.vue'
import PlayerSessionsTab from './Partials/PlayerSessionsTab.vue'
import PlayerIPAddressesTab from './Partials/PlayerIPAddressesTab.vue'
import PlayerAuditingTab from './Partials/PlayerAuditingTab.vue'

const { can } = usePermissions()

const props = defineProps<AdminSharedPageProps & AdminInertiaPageProps['manage/Players/PlayerShow']>()
const error = ref<string|null>(null)
const connectionFlagged = ref(props.player.connection_flagged)
const isUpdatingConnectionFlag = ref(false)
const connectionFlagUpdateSuccess = ref(false)

const tabs = [
    { id: 'overview', label: 'Overview' },
    ...(can('web.manage.uuid_bans.view') || can('web.manage.warnings.view')
        ? [{ id: 'infractions', label: 'Infractions' }]
        : []),
    ...(can('web.manage.homes.view') ? [{ id: 'player-created', label: 'Homes' }] : []),
    { id: 'sessions', label: 'Sessions' },
    ...(can('web.manage.players.view_ips') ? [{ id: 'ip-addresses', label: 'IP Addresses' }] : []),
    ...(props.is_admin ? [{ id: 'auditing', label: 'Auditing' }] : []),
]
const activeTab = ref('overview')

const isRefreshingAlias = ref(false)
const hasLastLocation = computed(() => {
    const coordinates = [
        props.player.last_location_x,
        props.player.last_location_y,
        props.player.last_location_z,
        props.player.last_location_yaw,
        props.player.last_location_pitch,
    ]

    return coordinates.every((coordinate) => typeof coordinate === 'number' && Number.isFinite(coordinate))
})
const numberFormatter = new Intl.NumberFormat(undefined)

async function refreshAlias() {
    isRefreshingAlias.value = true

    try {
        const response = await axios.post<App.Http.Data.MinecraftPlayerData>(
            '/manage/players/' + props.player.id + '/alias/refresh',
        )
        const player = response.data
        router.replace({
            props: (currentProps) => ({
                ...currentProps,
                player: player,
                success: 'Alias successfully refreshed',
            })
        })
    } catch (e) {
        error.value = axios.isAxiosError<{ message?: string }>(e)
            ? e.response?.data?.message ?? e.message
            : e instanceof Error ? e.message : 'Unable to refresh the player alias.'
    } finally {
        isRefreshingAlias.value = false
    }
}

async function updateConnectionFlag(value: boolean) {
    if (isUpdatingConnectionFlag.value) return

    error.value = null
    connectionFlagUpdateSuccess.value = false
    isUpdatingConnectionFlag.value = true

    try {
        const response = await axios.patch<{ connection_flagged: boolean }>(
            '/manage/players/' + props.player.id + '/connection-flagged',
            { connection_flagged: value },
        )
        connectionFlagged.value = response.data.connection_flagged
        connectionFlagUpdateSuccess.value = true
    } catch (e) {
        error.value = axios.isAxiosError<{ message?: string }>(e)
            ? e.response?.data?.message ?? e.message
            : e instanceof Error ? e.message : 'Unable to update the connection alert flag.'
    } finally {
        isUpdatingConnectionFlag.value = false
    }
}
</script>

<template>
    <div class="space-y-5">
        <Head :title="'Viewing Player: ' + (player.alias ?? player.uuid)" />

        <PageHeader
            title="Player Details"
            description="Review this player's profile, activity, and server history."
        >
            <template #actions v-if="can('web.manage.players.edit')">
                <OutlinedButton variant="secondary" @click="refreshAlias">
                    <Spinner v-if="isRefreshingAlias" />
                    <span v-else class="flex flex-row items-center justify-center gap-2">
                        <SvgIcon :svg="Icons.refresh" />
                        <span v-if="player.alias">Refetch Alias</span>
                        <span v-else>Fetch Alias</span>
                    </span>
                </OutlinedButton>

                <OutlinedButton
                    variant="secondary"
                    :class="connectionFlagged ? 'border-danger bg-danger/10 text-danger hover:bg-danger/20' : ''"
                    :disabled="isUpdatingConnectionFlag"
                    :aria-pressed="connectionFlagged"
                    @click="updateConnectionFlag(!connectionFlagged)"
                >
                    <Spinner v-if="isUpdatingConnectionFlag" />
                    <span v-else class="flex flex-row items-center justify-center gap-2">
                        <SvgIcon :svg="connectionFlagged ? Icons.check : Icons.flag" />
                        <span>{{ connectionFlagged ? 'Alerting on connect' : 'Alert on connect' }}</span>
                    </span>
                </OutlinedButton>

                <LinkButton :href="Routes.manage.players.edit(player.id)" variant="outline">
                    <SvgIcon :svg="Icons.pencil" />
                    Edit Player
                </LinkButton>
            </template>
        </PageHeader>

        <SuccessAlert v-if="success" :message="success" />
        <SuccessAlert
            v-if="connectionFlagUpdateSuccess"
            message="Connection alert flag updated."
        />
        <ErrorAlert v-if="error" :errors="[error]" />

        <Card padding="none" class="overflow-hidden rounded-[var(--radius-md)] border border-border bg-surface">
            <div class="flex flex-col gap-5 p-5 sm:flex-row sm:items-center sm:gap-5 sm:p-6">
                <MinecraftAvatar :uuid="player.uuid" :size="72" class="shrink-0 rounded-lg shadow-sm" />
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Minecraft player #{{ player.id }}
                        </p>
                        <Pill v-if="connectionFlagged" variant="danger" size="sm">
                            Connection flagged
                        </Pill>
                    </div>
                    <h2 class="mt-1 truncate text-xl font-semibold text-foreground sm:text-2xl">
                        {{ player.alias ?? 'Unknown player' }}
                    </h2>
                    <p v-if="player.nickname" class="mt-1 truncate text-sm text-muted">
                        Nickname: <span class="font-medium text-foreground">{{ player.nickname }}</span>
                    </p>
                    <div class="mt-1 flex min-w-0 items-center gap-1">
                        <p class="min-w-0 break-all font-mono text-sm text-muted">{{ player.uuid }}</p>
                        <CopyIconButton :text="player.uuid" label="player UUID" />
                    </div>
                </div>
                <div class="pt-4 sm:w-64 sm:shrink-0 sm:pl-5 sm:pt-0">
                    <p class="text-xs font-semibold uppercase tracking-wide text-muted">Linked account</p>
                    <Link
                        v-if="player.account_id"
                        :href="Routes.manage.accounts.show(player.account_id)"
                        class="group mt-2 flex items-center justify-between gap-3 rounded-md border border-border bg-surface-muted/30 p-3 transition-colors hover:border-primary hover:bg-surface-hover"
                    >
                        <span class="flex min-w-0 items-center gap-3">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-info-soft text-info">
                                <SvgIcon :svg="Icons.link" class="size-4" aria-hidden="true" />
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-medium text-primary-active group-hover:underline">
                                    {{ player.account?.username ?? 'Account #' + player.account_id }}
                                </span>
                            </span>
                        </span>
                        <SvgIcon :svg="Icons.chevronRight" class="size-4 shrink-0 text-muted" aria-hidden="true" />
                    </Link>
                    <div v-else class="mt-2 flex items-center gap-3 rounded-md border border-dashed border-border p-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-muted text-muted">
                            <SvgIcon :svg="Icons.unlink" class="size-4" aria-hidden="true" />
                        </span>
                        <span class="text-sm text-muted">No account linked</span>
                    </div>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4 border-t border-border bg-surface-muted/30 p-4 sm:grid-cols-4 sm:gap-5 sm:px-6">
                <div>
                    <p class="text-xs font-medium text-muted">Created</p>
                    <p class="mt-1 text-sm font-semibold text-foreground">{{ format(player.created_at) }}</p>
                    <p class="mt-0.5 text-xs text-muted">{{ timeAgo(player.created_at) }}</p>
                </div>
                <div>
                    <p class="text-xs font-medium text-muted">Last updated</p>
                    <p class="mt-1 text-sm font-semibold text-foreground">{{ format(player.updated_at) }}</p>
                    <p class="mt-0.5 text-xs text-muted">{{ timeAgo(player.updated_at) }}</p>
                </div>
                <div>
                    <p class="text-xs font-medium text-muted">Last connected</p>
                    <p class="mt-1 text-sm font-semibold text-foreground">
                        {{ player.last_connected_at ? format(player.last_connected_at) : 'Never' }}
                    </p>
                    <p v-if="player.last_connected_at" class="mt-0.5 text-xs text-muted">
                        {{ timeAgo(player.last_connected_at) }}
                    </p>
                </div>
                <div>
                    <p class="text-xs font-medium text-muted">Last seen</p>
                    <p class="mt-1 text-sm font-semibold text-foreground">
                        {{ player.last_seen_at ? format(player.last_seen_at) : 'Never' }}
                    </p>
                    <p v-if="player.last_seen_at" class="mt-0.5 text-xs text-muted">
                        {{ timeAgo(player.last_seen_at) }}
                    </p>
                </div>
            </div>
        </Card>

        <Tabs
            v-model="activeTab"
            :tabs="tabs"
            id-prefix="player"
            ariaLabel="Player sections"
        />

        <TabPanel tab-id="overview" id-prefix="player" :active-tab="activeTab" class="space-y-4">
            <div class="grid gap-4 xl:grid-cols-2">
                <Card padding="none" class="overflow-hidden rounded-[var(--radius-md)] border border-border bg-surface">
                    <header class="border-b border-border p-4 sm:px-5">
                        <h2 class="text-base font-semibold text-foreground">Activity</h2>
                        <p class="mt-0.5 text-sm text-muted">Play time, chat status, and community activity.</p>
                    </header>
                    <div class="grid grid-cols-2 gap-3 p-4 sm:p-5">
                        <dl class="rounded-md border border-border p-3">
                            <dt class="text-xs text-muted">Play time</dt>
                            <dd class="mt-1 text-sm font-semibold tabular-nums text-foreground">{{ formatDuration(player.play_time) }}</dd>
                        </dl>
                        <dl class="rounded-md border border-border p-3">
                            <dt class="text-xs text-muted">AFK time</dt>
                            <dd class="mt-1 text-sm font-semibold tabular-nums text-foreground">{{ formatDuration(player.afk_time) }}</dd>
                        </dl>
                        <dl class="rounded-md border border-border p-3">
                            <dt class="text-xs text-muted">Chat status</dt>
                            <dd class="mt-2">
                                <Pill :variant="player.muted ? 'warning' : 'success'" size="sm">
                                    {{ player.muted ? 'Muted' : 'Not muted' }}
                                </Pill>
                            </dd>
                        </dl>
                        <dl class="rounded-md border border-border p-3">
                            <dt class="text-xs text-muted">Total votes</dt>
                            <dd class="mt-1 text-sm font-semibold tabular-nums text-foreground">
                                {{ numberFormatter.format(player.votes_count ?? 0) }}
                            </dd>
                        </dl>
                    </div>
                </Card>

                <Card padding="none" class="overflow-hidden rounded-[var(--radius-md)] border border-border bg-surface">
                    <header class="border-b border-border p-4 sm:px-5">
                        <h2 class="text-base font-semibold text-foreground">Block activity</h2>
                        <p class="mt-0.5 text-sm text-muted">Recorded building and movement totals.</p>
                    </header>
                    <div class="grid grid-cols-3 gap-2 p-4 sm:p-5">
                        <dl class="rounded-md border border-border p-2.5">
                            <dt class="text-xs leading-tight text-muted">Placed</dt>
                            <dd class="mt-1 text-sm font-semibold tabular-nums text-foreground">{{ numberFormatter.format(player.blocks_placed) }}</dd>
                        </dl>
                        <dl class="rounded-md border border-border p-2.5">
                            <dt class="text-xs leading-tight text-muted">Destroyed</dt>
                            <dd class="mt-1 text-sm font-semibold tabular-nums text-foreground">{{ numberFormatter.format(player.blocks_destroyed) }}</dd>
                        </dl>
                        <dl class="rounded-md border border-border p-2.5">
                            <dt class="text-xs leading-tight text-muted">Travelled</dt>
                            <dd class="mt-1 text-sm font-semibold tabular-nums text-foreground">{{ numberFormatter.format(player.blocks_travelled) }}</dd>
                        </dl>
                    </div>
                </Card>

                <Card padding="none" class="overflow-hidden rounded-[var(--radius-md)] border border-border bg-surface">
                    <header class="border-b border-border p-4 sm:px-5">
                        <h2 class="text-base font-semibold text-foreground">Movement</h2>
                        <p class="mt-0.5 text-sm text-muted">Current player movement attributes.</p>
                    </header>
                    <div class="grid grid-cols-2 gap-3 p-4 sm:p-5">
                        <dl class="rounded-md border border-border p-3">
                            <dt class="text-xs text-muted">Walk speed</dt>
                            <dd class="mt-1 text-sm font-medium tabular-nums text-foreground">{{ player.walk_speed }}</dd>
                        </dl>
                        <dl class="rounded-md border border-border p-3">
                            <dt class="text-xs text-muted">Fly speed</dt>
                            <dd class="mt-1 text-sm font-medium tabular-nums text-foreground">{{ player.fly_speed }}</dd>
                        </dl>
                    </div>
                </Card>

                <Card padding="none" class="overflow-hidden rounded-[var(--radius-md)] border border-border bg-surface">
                    <header class="flex items-center justify-between gap-3 border-b border-border p-4 sm:px-5">
                        <div>
                            <h2 class="text-base font-semibold text-foreground">Last location</h2>
                            <p class="mt-0.5 text-sm text-muted">Most recent recorded position.</p>
                        </div>
                        <CopyIconButton
                            :text="formatLocationCoordinates([
                                player.last_location_x,
                                player.last_location_y,
                                player.last_location_z,
                                player.last_location_yaw,
                                player.last_location_pitch,
                            ])"
                            label="location coordinates"
                        />
                    </header>
                    <div class="space-y-3 p-4 sm:p-5">
                        <template v-if="hasLastLocation">
                            <dl class="rounded-md border border-border p-3">
                                <dt class="text-xs text-muted">World UUID</dt>
                                <dd class="mt-1 break-all font-mono text-xs text-foreground">
                                    {{ player.last_location_world_uuid ?? 'Not recorded' }}
                                </dd>
                            </dl>
                            <div class="grid grid-cols-3 gap-2">
                                <dl class="rounded-md border border-border p-2.5">
                                    <dt class="text-xs text-muted">X</dt>
                                    <dd class="mt-1 text-sm font-medium tabular-nums text-foreground">{{ player.last_location_x }}</dd>
                                </dl>
                                <dl class="rounded-md border border-border p-2.5">
                                    <dt class="text-xs text-muted">Y</dt>
                                    <dd class="mt-1 text-sm font-medium tabular-nums text-foreground">{{ player.last_location_y }}</dd>
                                </dl>
                                <dl class="rounded-md border border-border p-2.5">
                                    <dt class="text-xs text-muted">Z</dt>
                                    <dd class="mt-1 text-sm font-medium tabular-nums text-foreground">{{ player.last_location_z }}</dd>
                                </dl>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <dl class="rounded-md border border-border p-3">
                                    <dt class="text-xs text-muted">Pitch</dt>
                                    <dd class="mt-1 text-sm font-medium tabular-nums text-foreground">{{ player.last_location_pitch }}</dd>
                                </dl>
                                <dl class="rounded-md border border-border p-3">
                                    <dt class="text-xs text-muted">Yaw</dt>
                                    <dd class="mt-1 text-sm font-medium tabular-nums text-foreground">{{ player.last_location_yaw }}</dd>
                                </dl>
                            </div>
                        </template>
                        <p v-else class="rounded-md border border-dashed border-border p-3 text-sm text-muted">
                            No location has been recorded for this player yet.
                        </p>
                    </div>
                </Card>

            </div>
        </TabPanel>

        <PlayerInfractionsTab :player="player" :active-tab="activeTab" />
        <PlayerCreatedTab :player="player" :active-tab="activeTab" />
        <PlayerSessionsTab :player="player" :active-tab="activeTab" />
        <PlayerIPAddressesTab :player="player" :active-tab="activeTab" />
        <PlayerAuditingTab v-if="props.is_admin" :player="player" :active-tab="activeTab" />
    </div>
</template>
