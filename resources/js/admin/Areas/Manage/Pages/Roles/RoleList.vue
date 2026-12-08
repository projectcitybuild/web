<script setup lang="ts">
import { computed, ref } from 'vue'
import { Routes } from '../../../../Navigation/Routes'
import { Deferred, Head } from '@inertiajs/vue3'
import RoleListTable from './Partials/RoleListTable.vue'
import SuccessAlert from '../../../../Components/SuccessAlert.vue'
import SvgIcon from '../../../../Components/SvgIcon.vue'
import SpinnerRow from '../../../../Components/SpinnerRow.vue'
import usePermissions from '../../../../Composables/usePermissions'
import { Icons } from '../../../../Components/SvgIcon.vue'
import PageHeader from '../../../../Components/PageHeader.vue'
import ListPage from '../../../../Components/ListPage.vue'
import LinkButton from '../../../../Components/LinkButton.vue'
import FilledButton from '../../../../Components/FilledButton.vue'
import OutlinedButton from '../../../../Components/OutlinedButton.vue'
import Dialog from '../../../../Components/Dialog.vue'
import { useServerListSorting } from '../../../../Composables/useTableSorting'
import useRolePermissionPreview, { type RolePermissionPreview } from '../../../../Composables/useRolePermissionPreview'
import RoleManagementTabs from './Partials/RoleManagementTabs.vue'

const { can } = usePermissions()

type RoleListData = App.Http.Data.AdminRoleData & { permission_names: string[] }

interface Props extends Omit<AdminSharedPageProps & AdminInertiaPageProps['manage/Roles/RoleList'], 'roles'> {
    roles?: RoleListData[],
}

const props = defineProps<Props>()
const onSort = useServerListSorting(() => ({ sort: props.sort, direction: props.direction }))
const rolePreviewDialog = ref<InstanceType<typeof Dialog> | null>(null)
const selectedRoleIds = ref<number[]>([])
const { activeRoles, isPreviewing, startPreview } = useRolePermissionPreview()

const selectedRoles = computed(() => (props.roles ?? [])
    .filter(role => selectedRoleIds.value.includes(role.id))
    .map((role): RolePermissionPreview => ({
        id: role.id,
        name: role.name,
        is_admin: role.is_admin,
        permission_names: role.permission_names,
    })))

function openRolePreview(): void {
    selectedRoleIds.value = activeRoles.value?.map(role => role.id) ?? []
    rolePreviewDialog.value?.open()
}

function applyRolePreview(): void {
    if (selectedRoles.value.length === 0) {
        return
    }

    startPreview(selectedRoles.value)
    rolePreviewDialog.value?.close()
}
</script>

<template>
    <Head title="Manage Roles"/>

    <div class="space-y-6">
    <PageHeader title="Roles" description="Manage roles and the access granted to their members.">
        <template #actions>
            <FilledButton
                variant="secondary"
                :disabled="!props.roles?.length"
                @click="openRolePreview"
            >
                {{ isPreviewing ? 'Update preview' : 'Preview roles' }}
            </FilledButton>
            <LinkButton
                v-if="can('web.manage.roles.edit')"
                :href="Routes.manage.roles.create"
                variant="primary"
            >
                <SvgIcon :svg="Icons.plus" aria-hidden="true" />
                Create Role
            </LinkButton>
        </template>
    </PageHeader>

    <RoleManagementTabs active-tab="roles" />

    <section>
        <SuccessAlert v-if="success" :message="success" class="mb-4"/>

        <ListPage :count="props.roles?.length" count-label="roles">
            <Deferred data="roles">
                <template #fallback>
                    <SpinnerRow />
                </template>

                <RoleListTable
                    :roles="props.roles ?? []"
                    :sort="props.sort"
                    :direction="props.direction"
                    :on-sort="onSort"
                />
            </Deferred>
        </ListPage>
    </section>

    <Dialog
        ref="rolePreviewDialog"
        aria-labelledby="role-preview-title"
    >
        <div class="p-8">
            <h2 id="role-preview-title" class="text-lg font-semibold">Preview role access</h2>
            <p class="mt-4 max-w-96 break-words text-sm text-muted">
                Select one or more roles. Their permissions are combined for this visual preview only.
                Server authorization and page data remain unchanged.
            </p>

            <fieldset class="mt-6 grid max-h-80 gap-2 overflow-y-auto" aria-label="Roles to preview">
                <label
                    v-for="role in props.roles ?? []"
                    :key="role.id"
                    class="flex cursor-pointer items-start gap-3 rounded-md border border-border p-3 hover:bg-surface-hover"
                >
                    <input
                        v-model="selectedRoleIds"
                        :value="role.id"
                        type="checkbox"
                        class="mt-0.5 size-4 rounded border-border-strong accent-primary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-focus"
                    >
                    <span class="grid gap-1">
                        <span class="font-medium text-foreground">{{ role.name }}</span>
                        <span class="text-xs text-muted">
                            {{ role.is_admin ? 'Administrator access' : `${role.permission_names.length} permissions` }}
                        </span>
                    </span>
                </label>
            </fieldset>
        </div>

        <div class="flex flex-col justify-stretch gap-2 bg-surface-muted px-8 py-6 md:flex-row md:justify-stretch">
            <OutlinedButton variant="secondary" class="grow" @click="rolePreviewDialog?.close()">
                Cancel
            </OutlinedButton>
            <FilledButton
                variant="primary"
                class="grow"
                :disabled="selectedRoleIds.length === 0"
                @click="applyRolePreview"
            >
                {{ isPreviewing ? 'Update preview' : 'Start preview' }}
            </FilledButton>
        </div>
    </Dialog>
    </div>
</template>
