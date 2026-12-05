<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { Routes } from '../../../../Navigation/Routes'
import Badge from '../../../../Components/Badge.vue'
import PageHeader from '../../../../Components/PageHeader.vue'
import { format } from '../../../../Utilities/DateFormatter'

const props = defineProps<AdminPageProps<'review/SecurityAlerts/SecurityAlertList'>>()

const filterForm = useForm({ ...props.filters })

function applyFilters(): void {
    router.get(Routes.review.securityAlerts.list, filterForm.data(), {
        preserveState: true,
        replace: true,
    })
}

function paginationLabel(label: string): string {
    return label.replace(/&laquo;|&raquo;/g, '').trim()
}

function statusVariant(status: string): 'warning' | 'primary' | 'success' {
    if (status === 'closed') {
        return 'success'
    }

    return status === 'investigating' ? 'primary' : 'warning'
}

function severityVariant(severity: string): 'danger' | 'warning' | 'primary' | 'default' {
    if (severity === 'critical' || severity === 'high') {
        return 'danger'
    }

    return severity === 'medium' ? 'warning' : 'default'
}
</script>

<template>
    <Head title="Security Alerts" />

    <div class="space-y-4">
        <PageHeader
            title="Security Alerts"
            description="Review security detections submitted by the game server."
        />

        <form
            class="grid gap-3 rounded-xl border border-border bg-surface p-4 sm:grid-cols-2 lg:grid-cols-5"
            @submit.prevent="applyFilters"
        >
            <label class="space-y-1 text-sm font-medium text-foreground">
                Status
                <select v-model="filterForm.status" class="w-full rounded-md border-border bg-surface text-foreground">
                    <option value="">All statuses</option>
                    <option value="open">Open</option>
                    <option value="investigating">Investigating</option>
                    <option value="closed">Closed</option>
                </select>
            </label>
            <label class="space-y-1 text-sm font-medium text-foreground">
                Severity
                <select v-model="filterForm.severity" class="w-full rounded-md border-border bg-surface text-foreground">
                    <option value="">All severities</option>
                    <option value="low">Low</option>
                    <option value="medium">Medium</option>
                    <option value="high">High</option>
                    <option value="critical">Critical</option>
                </select>
            </label>
            <label class="space-y-1 text-sm font-medium text-foreground">
                Type
                <select v-model="filterForm.type" class="w-full rounded-md border-border bg-surface text-foreground">
                    <option value="">All types</option>
                    <option v-for="type in typeOptions" :key="type" :value="type">{{ type }}</option>
                </select>
            </label>
            <label class="space-y-1 text-sm font-medium text-foreground">
                Player
                <input
                    v-model="filterForm.player"
                    type="search"
                    maxlength="64"
                    placeholder="UUID or name"
                    class="w-full rounded-md border-border bg-surface text-foreground"
                >
            </label>
            <label class="space-y-1 text-sm font-medium text-foreground">
                Assigned staff
                <select v-model="filterForm.assigned_to" class="w-full rounded-md border-border bg-surface text-foreground">
                    <option value="">Anyone</option>
                    <option v-for="staff in staffOptions" :key="staff.id" :value="String(staff.id)">{{ staff.name }}</option>
                </select>
            </label>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-5">
                <button
                    type="submit"
                    class="rounded-md bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary-active"
                    :disabled="filterForm.processing"
                >
                    Apply filters
                </button>
                <Link
                    :href="Routes.review.securityAlerts.list"
                    class="rounded-md border border-border px-4 py-2 text-sm font-medium text-foreground hover:bg-surface-hover"
                >
                    Clear
                </Link>
            </div>
        </form>

        <div v-if="alerts.data.length" class="overflow-x-auto rounded-xl border border-border bg-surface">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead class="border-b border-border bg-surface-muted text-xs uppercase text-muted">
                    <tr>
                        <th scope="col" class="px-4 py-3">Severity</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                        <th scope="col" class="px-4 py-3">Alert</th>
                        <th scope="col" class="px-4 py-3">Player</th>
                        <th scope="col" class="px-4 py-3">First seen</th>
                        <th scope="col" class="px-4 py-3">Last seen</th>
                        <th scope="col" class="px-4 py-3">Count</th>
                        <th scope="col" class="px-4 py-3">Assigned</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="alert in alerts.data" :key="alert.id" class="hover:bg-surface-hover">
                        <td class="space-y-1 px-4 py-3">
                            <Badge :variant="severityVariant(alert.severity)" size="sm">{{ alert.severity }}</Badge>
                        </td>
                        <td class="px-4 py-3">
                            <Badge :variant="statusVariant(alert.status)" size="sm">{{ alert.status }}</Badge>
                        </td>
                        <td class="px-4 py-3">
                            <Link
                                :href="Routes.review.securityAlerts.show(alert.id)"
                                class="font-semibold text-primary hover:underline"
                            >
                                {{ alert.type }}
                            </Link>
                        </td>
                        <td class="px-4 py-3 text-foreground">
                            <span>{{ alert.player_name ?? 'Unknown' }}</span>
                            <span v-if="alert.player_uuid" class="mt-1 block font-mono text-xs text-muted">{{ alert.player_uuid }}</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-muted">{{ format(alert.first_seen_at) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-muted">{{ format(alert.last_seen_at) }}</td>
                        <td class="px-4 py-3 font-semibold text-foreground">{{ alert.occurrence_count }}</td>
                        <td class="px-4 py-3 text-muted">{{ alert.assignee_name ?? 'Unassigned' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-else class="rounded-xl border border-dashed border-border-strong bg-surface p-8 text-center">
            <h2 class="text-base font-semibold text-foreground">No security alerts found</h2>
            <p class="mt-1 text-sm text-muted">Alerts matching these filters will appear here.</p>
        </div>

        <nav v-if="alerts.links.length > 3" aria-label="Security alert pages" class="flex flex-wrap gap-2">
            <Link
                v-for="link in alerts.links"
                :key="link.label"
                :href="link.url ?? '#'"
                :preserve-scroll="true"
                class="rounded border px-3 py-2 text-sm"
                :class="link.active
                    ? 'border-primary bg-primary text-primary-foreground'
                    : 'border-border bg-surface text-foreground'"
                :aria-disabled="link.url === null"
            >
                {{ paginationLabel(link.label) }}
            </Link>
        </nav>
    </div>
</template>
