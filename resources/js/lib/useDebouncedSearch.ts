import { onBeforeUnmount, watch, type Ref } from 'vue';

export function useDebouncedSearch(
    source: Ref<string>,
    onTrigger: () => void,
    delayMs = 300,
): { cancel: () => void } {
    let timer: ReturnType<typeof setTimeout> | null = null;

    const cancel = (): void => {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    };

    watch(source, () => {
        cancel();
        timer = setTimeout(() => {
            timer = null;
            onTrigger();
        }, delayMs);
    });

    onBeforeUnmount(cancel);

    return { cancel };
}
