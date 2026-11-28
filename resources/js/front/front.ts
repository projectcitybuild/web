import { createApp } from 'vue'
import DonationDialog from './DonationDialog.vue'
import InstagramCarousel from './InstagramCarousel.vue'

// Inform Vite where static assets are located
import.meta.glob([
    '../../images/**',
]);

import './player-report-form'

import './menu-toggles'
import './sticky-navbar'
import './donation-background'
import './home-reveal'
import './server-address-copy'

document.querySelectorAll<HTMLElement>('[data-session-activity-scroll]').forEach(scrollContainer => {
    scrollContainer.scrollLeft = scrollContainer.scrollWidth
})

const playerSkinViewerContainer = document.querySelector<HTMLElement>('[data-player-skin-viewer]')

if (playerSkinViewerContainer) {
    void import('./player-skin-viewer')
        .then(({ mountPlayerSkinViewer }) => {
            mountPlayerSkinViewer(playerSkinViewerContainer)
        })
        .catch(error => {
            console.error('Unable to load the 3D player skin viewer.', error)

            const fallback = playerSkinViewerContainer.querySelector<HTMLImageElement>('[data-player-skin-fallback]')
            const status = playerSkinViewerContainer.querySelector<HTMLElement>('[data-player-skin-status]')

            if (fallback) {
                fallback.hidden = false
                fallback.classList.remove('hidden')
            }

            if (status) {
                status.textContent = '3D preview unavailable. Showing a static preview.'
            }
        })
}

const instagramCarouselElement = document.querySelector<HTMLElement>('#instagram-carousel-app')

if (instagramCarouselElement) {
    createApp(InstagramCarousel).mount(instagramCarouselElement)
}

const donationDialogElement = document.querySelector<HTMLElement>('#donation-dialog-app')

if (donationDialogElement) {
    const { authenticated, checkoutUrl, csrfToken, loginUrl } = donationDialogElement.dataset

    if (authenticated === undefined || !checkoutUrl || !csrfToken || !loginUrl) {
        throw new Error('The donation dialog is missing required configuration.')
    }

    createApp(DonationDialog, {
        authenticated: authenticated === 'true',
        checkoutUrl,
        csrfToken,
        loginUrl,
    }).mount(donationDialogElement)
}
