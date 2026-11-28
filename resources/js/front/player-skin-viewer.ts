import { SkinViewer } from 'skinview3d'

const showStaticFallback = (
    canvas: HTMLCanvasElement,
    fallback: HTMLImageElement,
    status: HTMLElement,
): void => {
    canvas.classList.add('hidden')
    fallback.hidden = false
    fallback.classList.remove('hidden')
    status.textContent = '3D preview unavailable. Showing a static preview.'
}

export const mountPlayerSkinViewer = (container: HTMLElement): void => {
    const canvas = container.querySelector<HTMLCanvasElement>('[data-player-skin-canvas]')
    const fallback = container.querySelector<HTMLImageElement>('[data-player-skin-fallback]')
    const status = container.querySelector<HTMLElement>('[data-player-skin-status]')
    const skinUrl = container.dataset.skinUrl

    if (!canvas || !fallback || !status || !skinUrl) {
        throw new Error('The player skin viewer is missing required markup or skin URL.')
    }

    let viewer: SkinViewer

    try {
        viewer = new SkinViewer({
            canvas,
            width: Math.max(container.clientWidth, 1),
            height: Math.max(container.clientHeight, 1),
        })
    } catch (error) {
        console.error('Unable to initialize the 3D player skin viewer.', error)
        showStaticFallback(canvas, fallback, status)

        return
    }

    viewer.controls.enableRotate = true
    viewer.controls.enablePan = false
    viewer.controls.enableZoom = false

    const resizeViewer = (): void => {
        const width = Math.round(container.clientWidth)
        const height = Math.round(container.clientHeight)

        if (width > 0 && height > 0) {
            viewer.setSize(width, height)
        }
    }

    const resizeObserver = new ResizeObserver(resizeViewer)
    resizeObserver.observe(container)

    const disposeViewer = (event: PageTransitionEvent): void => {
        if (event.persisted) {
            return
        }

        resizeObserver.disconnect()
        viewer.dispose()
    }

    window.addEventListener('pagehide', disposeViewer, { once: true })

    void viewer.loadSkin(skinUrl)
        .then(() => {
            status.classList.add('hidden')
        })
        .catch(error => {
            console.error('Unable to load the player skin texture.', error)
            resizeObserver.disconnect()
            window.removeEventListener('pagehide', disposeViewer)
            viewer.dispose()
            showStaticFallback(canvas, fallback, status)
        })
}
