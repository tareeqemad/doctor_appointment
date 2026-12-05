import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Whether a session's video can be joined now, kept current while the page stays open: the button
 * appears when the window opens (minutes before the session) and goes when it closes, without a reload.
 * `video` is Appointment::videoForClient(): { video_url, is_video_open, video_opens_at, video_closes_at, video_opens }.
 */
export function useVideoWindow() {
    const now = ref(Date.now());
    let timer = null;
    onMounted(() => (timer = setInterval(() => (now.value = Date.now()), 30_000)));
    onBeforeUnmount(() => clearInterval(timer));

    const isOpen = (video) => Boolean(video?.video_url) && now.value >= Date.parse(video.video_opens_at) && now.value <= Date.parse(video.video_closes_at);
    const isAhead = (video) => Boolean(video?.video_url) && now.value < Date.parse(video.video_opens_at);

    return { isOpen, isAhead };
}
