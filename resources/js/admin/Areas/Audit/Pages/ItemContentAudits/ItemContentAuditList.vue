<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { Routes } from '../../../../Navigation/Routes'
import Badge from '../../../../Components/Badge.vue'
import PageHeader from '../../../../Components/PageHeader.vue'
import { format } from '../../../../Utilities/DateFormatter'

const props = defineProps<AdminPageProps<'audit/ItemContentAudits/ItemContentAuditList'>>()
const filterForm = useForm({ ...props.filters })

function applyFilters(): void {
    router.get(Routes.audit.itemContentAudits.list, filterForm.data(), {
        preserveState: true,
        replace: true,
    })
}

function paginationLabel(label: string): string {
    return label.replace(/&laquo;|&raquo;/g, '').trim()
}

function statusVariant(status: string): 'warning' | 'success' | 'danger' | 'default' {
    if (status === 'clean') {
        return 'success'
    }

    if (status === 'flagged') {
        return 'danger'
    }

    if (status === 'failed') {
        return 'warning'
    }

    return 'default'
}

function statusLabel(status: string): string {
    return {
        pending: 'Pending moderation',
        clean: 'Moderated - clean',
        flagged: 'Moderated - flagged',
        failed: 'Failed / awaiting retry',
    }[status] ?? status
}
</script>

<template>
    <Head title="Item Content Audits" />

    <div class="space-y-4">
        <PageHeader
            title="Item Content Audits"
            description="Search retained item text and moderation results. Expired content is not shown."
        />

        <form
            class="grid gap-3 rounded-xl border border-border bg-surface p-4 sm:grid-cols-2 lg:grid-cols-4"
            @submit.prevent="applyFilters"
        >
            <label class="space-y-1 text-sm font-medium text-foreground">
                Player name or UUID
                <input
                    v-model="filterForm.player"
                    type="search"
                    maxlength="64"
                    class="w-full rounded-md border-border bg-surface text-foreground"
                >
            </label>
            <label class="space-y-1 text-sm font-medium text-foreground">
                From
                <input v-model="filterForm.from" type="date" class="w-full rounded-md border-border bg-surface text-foreground">
            </label>
            <label class="space-y-1 text-sm font-medium text-foreground">
                To
                <input v-model="filterForm.to" type="date" class="w-full rounded-md border-border bg-surface text-foreground">
            </label>
            <label class="space-y-1 text-sm font-medium text-foreground">
                Content type
                <select v-model="filterForm.content_type" class="w-full rounded-md border-border bg-surface text-foreground">
                    <option value="">All types</option>
                    <option v-for="contentType in contentTypes" :key="contentType" :value="contentType">
                        {{ contentType }}
                    </option>
                </select>
            </label>
            <label class="space-y-1 text-sm font-medium text-foreground">
                Moderation status
                <select v-model="filterForm.moderation_status" class="w-full rounded-md border-border bg-surface text-foreground">
                    <option value="">All statuses</option>
                    <option v-for="status in moderationStatuses" :key="status" :value="status">
                        {{ statusLabel(status) }}
                    </option>
                </select>
            </label>
            <label class="space-y-1 text-sm font-medium text-foreground">
                Flagged category
                <input
                    v-model="filterForm.category"
                    type="search"
                    maxlength="64"
                    placeholder="e.g. harassment"
                    class="w-full rounded-md border-border bg-surface text-foreground"
                >
            </label>
            <label class="space-y-1 text-sm font-medium text-foreground">
                Severity
                <select v-model="filterForm.severity" class="w-full rounded-md border-border bg-surface text-foreground">
                    <option value="">All severities</option>
                    <option v-for="severity in severities" :key="severity" :value="severity">
                        {{ severity }}
                    </option>
                </select>
            </label>
            <label class="space-y-1 text-sm font-medium text-foreground">
                Search retained text
                <input
                    v-model="filterForm.content"
                    type="search"
                    maxlength="200"
                    class="w-full rounded-md border-border bg-surface text-foreground"
                >
            </label>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                <button
                    type="submit"
                    class="rounded-md bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary-active"
                    :disabled="filterForm.processing"
                >
                    Search
                </button>
                <Link
                    :href="Routes.audit.itemContentAudits.list"
                    class="rounded-md border border-border px-4 py-2 text-sm font-medium text-foreground hover:bg-surface-hover"
                >
                    Clear
                </Link>
            </div>
        </form>

        <div v-if="records.data.length" class="space-y-3">
            <article
                v-for="record in records.data"
                :key="record.id"
                class="space-y-3 rounded-xl border border-border bg-surface p-4"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="space-y-1">
                        <p class="font-semibold text-foreground">
                            {{ record.player.name ?? 'Unknown player' }}
                            <span class="ml-1 font-mono text-xs font-normal text-muted">{{ record.player.uuid }}</span>
                        </p>
                        <p class="text-xs text-muted">
                            {{ record.content_type }} · {{ format(record.occurred_at) }} · Event {{ record.event_id }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Badge :variant="statusVariant(record.moderation_status)" size="sm">
                            {{ statusLabel(record.moderation_status) }}
                        </Badge>
                        <Badge v-if="record.severity" variant="danger" size="sm">
                            {{ record.severity }}
                        </Badge>
                    </div>
                </div>

                <ul v-if="record.findings.length" class="space-y-1 text-sm">
                    <li v-for="(finding, index) in record.findings" :key="`${finding.field_path ?? 'unknown'}-${finding.category}-${index}`">
                        <span class="font-mono text-xs text-primary">{{ finding.field_path ?? 'Unknown field' }}</span>
                        <span class="text-muted"> · {{ finding.category }} · {{ finding.severity }}</span>
                        <span v-if="finding.provider" class="text-muted"> · {{ finding.provider }}</span>
                    </li>
                </ul>

                <details>
                    <summary class="cursor-pointer text-sm font-medium text-primary">View retained text fields</summary>
                    <dl class="mt-2 divide-y divide-border rounded-lg bg-surface-muted px-3">
                        <div
                            v-for="(text, fieldPath) in record.content_fields"
                            :key="fieldPath"
                            class="grid gap-1 py-2 sm:grid-cols-[12rem_1fr]"
                        >
                            <dt class="font-mono text-xs text-muted">{{ fieldPath }}</dt>
                            <dd class="whitespace-pre-wrap break-words text-sm text-foreground">{{ text }}</dd>
                        </div>
                    </dl>
                </details>
            </article>
        </div>

        <div v-else class="rounded-xl border border-dashed border-border-strong bg-surface p-8 text-center">
            <h2 class="text-base font-semibold text-foreground">No retained item content found</h2>
            <p class="mt-1 text-sm text-muted">Try different filters or search terms.</p>
        </div>

        <nav v-if="records.links.length > 3" aria-label="Item content audit pages" class="flex flex-wrap gap-2">
            <Link
                v-for="link in records.links"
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
