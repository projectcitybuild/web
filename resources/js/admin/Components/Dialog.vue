<script setup lang="ts">
import { onMounted, ref, useId } from 'vue'

defineExpose({
    open: open,
    close: close,
})

const dialog = ref<HTMLDialogElement>()
const id = useId()

function open() {
    dialog.value?.showModal()
}

function close() {
    dialog.value?.close()
}

onMounted(() => {
    const element = document.getElementById(id)

    element!.addEventListener('click', (event) => {
        const rect = element!.getBoundingClientRect()
        const isInDialog = rect.top <= event.clientY
            && event.clientY <= rect.top + rect.height
            && event.clientX > rect.left
            && event.clientX <= rect.left + rect.width

        if (!isInDialog) close()
    })
})
</script>

<template>
    <dialog
        :id="id"
        ref="dialog"
        class="m-auto max-h-[calc(100dvh-2rem)] w-[min(32rem,calc(100%-2rem))] overflow-y-auto rounded-lg border border-border bg-surface p-0 text-foreground shadow-xl backdrop:bg-black/50"
    >
        <slot />
    </dialog>
</template>
