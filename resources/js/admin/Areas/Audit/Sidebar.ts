import { Routes } from '../../Navigation/Routes'
import type { SidebarSection } from '../../Navigation/Sidebar'

export const sidebarMenu: SidebarSection[] = [
    {
        'title': 'Logs',
        children: [
            {
                title: 'System Logs',
                route: '/audit',
                icon: 'auditLogs',
            },
            {
                title: 'Command Usage',
                route: Routes.audit.commandExecutions,
                icon: 'prompt',
            },
            {
                title: 'OP Elevations',
                route: '/audit/op-elevations',
                icon: 'hourglass',
            },
            {
                title: 'Item Content',
                route: Routes.audit.itemContentAudits.list,
                icon: 'sword',
            },
        ]
    },
    {
        'title': 'Queues',
        children: [
            {
                title: 'Background Jobs',
                route: Routes.audit.backgroundJobs.throughput,
                icon: 'clockSearch',
            },
        ]
    },
]
