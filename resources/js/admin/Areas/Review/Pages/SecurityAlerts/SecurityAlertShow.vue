<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { Routes } from '../../../../Navigation/Routes'
import Badge from '../../../../Components/Badge.vue'
import PageHeader from '../../../../Components/PageHeader.vue'
import SuccessAlert from '../../../../Components/SuccessAlert.vue'
import Timeline from '../../../../Components/Timeline.vue'
import TimelineItem from '../../../../Components/TimelineItem.vue'
import { format } from '../../../../Utilities/DateFormatter'

const props = defineProps<AdminPageProps<'review/SecurityAlerts/SecurityAlertShow'>>()

const closeForm = useForm({ resolution_reason: '' })
const noteForm = useForm({ note: '' })

const actionLabels: Record<string, string> = {
    assigned: 'Assigned',
    unassigned: 'Unassigned',
    investigating: 'Marked as investigating',
    closed: 'Closed',
    reopened: 'Reopened',
    note_added: 'Internal note',
}

function assignToSelf(): void {
    router.post(Routes.review.securityAlerts.assignToSelf(props.alert.id))
}

function unassign(): void {
    router.delete(Routes.review.securityAlerts.unassign(props.alert.id))
}

function investigate(): void {
    router.post(Routes.review.securityAlerts.investigate(props.alert.id))
}

function closeAlert(): void {
    closeForm.post(Routes.review.securityAlerts.close(props.alert.id))
}

function reopen(): void {
    router.post(Routes.review.securityAlerts.reopen(props.alert.id))
}

function addNote(): void {
    noteForm.post(Routes.review.securityAlerts.addNote(props.alert.id), {
        onSuccess: () => noteForm.reset(),
    })
}

function deleteNote(noteId: number): void {
    router.delete(Routes.review.securityAlerts.deleteNote(props.alert.id, noteId), {
        preserveScroll: true,
    })
}

function prettyEvidence(evidence: Record<string, JsonValue>): string {
    return JSON.stringify(evidence, null, 2)
}
</script>

<template>
    <Head :title="`Security Alert · ${alert.type}`" />

    <div class="space-y-4">
        <SuccessAlert v-if="success" :message="success" />

        <PageHeader :title="alert.title" :description="alert.type">
            <template #actions>
                <Badge :variant="alert.severity === 'critical' || alert.severity === 'high' ? 'danger' : 'warning'">
                    {{ alert.severity }}
                </Badge>
                <Badge :variant="alert.status === 'closed' ? 'success' : alert.status === 'investigating' ? 'primary' : 'warning'">
                    {{ alert.status }}
                </Badge>
            </template>
        </PageHeader>

        <div class="grid gap-4 lg:grid-cols-3">
            <section class="space-y-4 lg:col-span-2">
                <article class="rounded-xl border border-border bg-surface p-5">
                    <h2 class="text-base font-semibold text-foreground">Alert details</h2>
                    <p class="mt-3 whitespace-pre-wrap text-sm leading-6 text-foreground">{{ alert.description }}</p>
                    <dl class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium uppercase text-muted">Detector</dt>
                            <dd class="mt-1 text-sm text-foreground">{{ alert.detector }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-muted">Player</dt>
                            <dd class="mt-1 text-sm text-foreground">
                                {{ alert.player?.name ?? 'Unknown' }}
                                <span v-if="alert.player?.uuid" class="block font-mono text-xs text-muted">{{ alert.player.uuid }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-muted">First seen</dt>
                            <dd class="mt-1 text-sm text-foreground">{{ format(alert.first_seen_at) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-muted">Last seen</dt>
                            <dd class="mt-1 text-sm text-foreground">{{ format(alert.last_seen_at) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-muted">Occurrences</dt>
                            <dd class="mt-1 text-sm text-foreground">{{ alert.occurrence_count }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-muted">Assigned staff</dt>
                            <dd class="mt-1 text-sm text-foreground">{{ alert.assignee?.name ?? 'Unassigned' }}</dd>
                        </div>
                    </dl>
                </article>

                <article class="rounded-xl border border-border bg-surface p-5">
                    <h2 class="text-base font-semibold text-foreground">Evidence</h2>
                    <pre class="mt-3 max-h-[32rem] overflow-auto rounded-lg bg-surface-muted p-4 text-xs leading-5 text-foreground">{{ prettyEvidence(alert.evidence) }}</pre>
                </article>

                <article class="rounded-xl border border-border bg-surface p-5">
                    <h2 class="text-base font-semibold text-foreground">Related audit events</h2>
                    <ul v-if="relatedAudits.length" class="mt-3 divide-y divide-border">
                        <li v-for="audit in relatedAudits" :key="audit.id" class="flex flex-wrap justify-between gap-2 py-3 text-sm">
                            <span class="text-foreground">{{ audit.event }}</span>
                            <time class="text-muted">{{ format(audit.created_at) }}</time>
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-sm text-muted">No related player audit events are available.</p>
                </article>

                <article class="rounded-xl border border-border bg-surface p-5">
                    <h2 class="text-base font-semibold text-foreground">Investigation history</h2>
                    <Timeline v-if="alert.activities.length" class="mt-3">
                        <TimelineItem
                            v-for="activity in alert.activities"
                            :key="activity.id"
                        >
                            <article class="space-y-1">
                                <div class="flex flex-wrap justify-between gap-2 text-sm">
                                    <span class="font-medium text-foreground">
                                        {{ actionLabels[activity.action] ?? activity.action }}
                                        <span v-if="activity.actor" class="font-normal text-muted">by {{ activity.actor }}</span>
                                    </span>
                                    <div class="flex items-center gap-2">
                                        <time class="text-muted">{{ format(activity.created_at) }}</time>
                                        <button
                                            v-if="canUpdate && activity.action === 'note_added' && activity.is_own"
                                            type="button"
                                            class="text-sm font-medium text-danger hover:underline"
                                            :aria-label="`Delete your internal note from ${format(activity.created_at)}`"
                                            @click="deleteNote(activity.id)"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </div>
                                <p v-if="activity.note" class="whitespace-pre-wrap text-sm leading-6 text-foreground">{{ activity.note }}</p>
                                <p v-if="activity.metadata?.resolution_reason" class="text-xs text-muted">
                                    Resolution: {{ activity.metadata.resolution_reason }}
                                </p>
                            </article>
                        </TimelineItem>
                    </Timeline>
                    <p v-else class="mt-2 text-sm text-muted">No staff activity has been recorded.</p>
                </article>
            </section>

            <aside class="space-y-4">
                <section v-if="canUpdate" class="space-y-4 rounded-xl border border-border bg-surface p-5">
                    <h2 class="text-base font-semibold text-foreground">Staff actions</h2>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="rounded-md border border-border px-3 py-2 text-sm font-medium text-foreground hover:bg-surface-hover"
                            @click="assignToSelf"
                        >
                            Assign to me
                        </button>
                        <button
                            v-if="alert.assignee"
                            type="button"
                            class="rounded-md border border-border px-3 py-2 text-sm font-medium text-foreground hover:bg-surface-hover"
                            @click="unassign"
                        >
                            Unassign
                        </button>
                    </div>

                    <template v-if="alert.status !== 'closed'">
                        <button
                            v-if="alert.status !== 'investigating'"
                            type="button"
                            class="w-full rounded-md border border-border px-3 py-2 text-sm font-medium text-foreground hover:bg-surface-hover"
                            @click="investigate"
                        >
                            Mark as investigating
                        </button>

                        <form class="space-y-2 border-t border-border pt-4" @submit.prevent="closeAlert">
                            <label class="block space-y-1 text-sm font-medium text-foreground">
                                Resolution reason
                                <select
                                    v-model="closeForm.resolution_reason"
                                    required
                                    class="w-full rounded-md border-border bg-surface text-foreground"
                                >
                                    <option value="" disabled>Select a reason</option>
                                    <option value="confirmed_violation">Confirmed violation</option>
                                    <option value="false_positive">False positive</option>
                                    <option value="handled_resolved">Handled / resolved</option>
                                    <option value="other">Other</option>
                                </select>
                            </label>
                            <p v-if="closeForm.errors.resolution_reason" class="text-sm text-danger">
                                {{ closeForm.errors.resolution_reason }}
                            </p>
                            <button
                                type="submit"
                                :disabled="closeForm.processing || !closeForm.resolution_reason"
                                class="w-full rounded-md bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary-active disabled:opacity-50"
                            >
                                Close alert
                            </button>
                        </form>
                    </template>
                    <button
                        v-else
                        type="button"
                        class="w-full rounded-md bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary-active"
                        @click="reopen"
                    >
                        Reopen alert
                    </button>

                    <form class="space-y-2 border-t border-border pt-4" @submit.prevent="addNote">
                        <label for="internal-note" class="block text-sm font-medium text-foreground">Internal note</label>
                        <textarea
                            id="internal-note"
                            v-model="noteForm.note"
                            required
                            maxlength="5000"
                            rows="4"
                            class="w-full rounded-md border-border bg-surface text-foreground"
                        />
                        <p v-if="noteForm.errors.note" class="text-sm text-danger">{{ noteForm.errors.note }}</p>
                        <button
                            type="submit"
                            :disabled="noteForm.processing || !noteForm.note.trim()"
                            class="w-full rounded-md border border-border px-3 py-2 text-sm font-medium text-foreground hover:bg-surface-hover disabled:opacity-50"
                        >
                            Add note
                        </button>
                    </form>
                </section>

                <section class="rounded-xl border border-border bg-surface p-5">
                    <h2 class="text-base font-semibold text-foreground">Event metadata</h2>
                    <dl class="mt-3 space-y-3 text-sm">
                        <div>
                            <dt class="text-xs font-medium uppercase text-muted">Event ID</dt>
                            <dd class="mt-1 break-all font-mono text-xs text-foreground">{{ alert.event_id }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-muted">Deduplication key</dt>
                            <dd class="mt-1 break-all font-mono text-xs text-foreground">{{ alert.deduplication_key }}</dd>
                        </div>
                        <div v-if="alert.closed_at">
                            <dt class="text-xs font-medium uppercase text-muted">Closed</dt>
                            <dd class="mt-1 text-foreground">{{ format(alert.closed_at) }} by {{ alert.closed_by_name ?? 'Unknown staff' }}</dd>
                            <dd class="mt-1 text-muted">{{ alert.resolution_reason }}</dd>
                        </div>
                    </dl>
                </section>

                <Link
                    :href="Routes.review.securityAlerts.list"
                    class="block rounded-md border border-border px-3 py-2 text-center text-sm font-medium text-foreground hover:bg-surface-hover"
                >
                    Back to security alerts
                </Link>
            </aside>
        </div>
    </div>
</template>
