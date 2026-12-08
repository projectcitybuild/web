import { createApp, h } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import * as Sentry from '@sentry/vue'
import type { DefineComponent } from 'vue'
import AdminAppLayout from './Layouts/Admin/AdminAppLayout.vue'
import { adminAreas, isAdminPathWithin } from './Navigation/useAdminNavigation'

type PageModule = {
    default: DefineComponent
}

const pages = import.meta.glob<PageModule>(
    ['./Areas/Manage/Pages/**/*.vue', './Areas/Review/Pages/**/*.vue', './Areas/Audit/Pages/**/*.vue']
)

createInertiaApp({
    resolve: (name, page) => {
        if (!page) {
            throw new Error(`Cannot resolve administrative page "${name}" without page URL.`)
        }

        const area = adminAreas.find(area => isAdminPathWithin(page.url, area.href))?.id

        if (!area) {
            throw new Error(`Cannot determine administrative area for "${page.url}".`)
        }

        const areaName = `${area[0].toUpperCase()}${area.slice(1)}`
        const loadPage = pages[`./Areas/${areaName}/Pages/${name}.vue`]

        if (!loadPage) {
            throw new Error(`Unable to resolve administrative page "${name}" for "${area}".`)
        }

        return loadPage().then(pageModule => {
            const component = pageModule.default
            component.layout = component.layout || AdminAppLayout

            return component
        })
    },
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) }).use(plugin)
        const sentryDsn = document.querySelector<HTMLMetaElement>('meta[name="sentry-dsn"]')?.content

        if (sentryDsn) {
            Sentry.init({ app, dsn: sentryDsn })
        }

        app.mount(el)
    },
})
