import { computed, readonly, ref } from 'vue'

export interface RolePermissionPreview {
    id: number
    name: string
    is_admin: boolean
    permission_names: string[]
}

const activeRoles = ref<RolePermissionPreview[] | null>(null)

export default function useRolePermissionPreview() {
    const isPreviewing = computed(() => activeRoles.value !== null)
    const permissions = computed(() => [
        ...new Set(activeRoles.value?.flatMap(role => role.permission_names) ?? []),
    ])
    const isAdmin = computed(() => activeRoles.value?.some(role => role.is_admin) ?? false)

    function startPreview(roles: RolePermissionPreview[]): void {
        activeRoles.value = roles.map(role => ({
            ...role,
            permission_names: [...role.permission_names],
        }))
    }

    function stopPreview(): void {
        activeRoles.value = null
    }

    return {
        activeRoles: readonly(activeRoles),
        isPreviewing,
        permissions,
        isAdmin,
        startPreview,
        stopPreview,
    }
}
