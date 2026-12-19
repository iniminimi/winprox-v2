@props(['portal' => false])

<div
    class="wp-help"
    x-data="{
        help: false,
        helpUnseen: false,
        helpFabShowQuestion: false,
        labels: @js(\App\Livewire\Components\HelpChat::labels()),
        helpVideoUrl: @js(asset('video/assistant_small.mp4')),
        helpVideoReady: false,
        init() {
            try {
                const key = 'wp_help_fab_page_count';
                const next = (parseInt(sessionStorage.getItem(key) || '0', 10) || 0) + 1;
                sessionStorage.setItem(key, String(next));
                this.helpFabShowQuestion = next % 3 === 0;
            } catch (e) {
                this.helpFabShowQuestion = false;
            }
        },
        preloadHelpVideo() {
            if (this.helpVideoReady) {
                return Promise.resolve();
            }
            return new Promise((resolve) => {
                const video = document.createElement('video');
                video.preload = 'auto';
                video.muted = true;
                video.playsInline = true;
                const done = () => {
                    this.helpVideoReady = true;
                    resolve();
                };
                video.oncanplaythrough = done;
                video.onerror = done;
                video.src = this.helpVideoUrl;
                video.load();
            });
        },
        restartHelpVideo() {
            this.$nextTick(() => {
                const video = this.$refs.helpVideo;
                if (! video) {
                    return;
                }
                video.currentTime = 0;
                video.play().catch(() => {});
            });
        },
        async toggleHelp() {
            if (this.help) {
                this.help = false;
                return;
            }
            await this.preloadHelpVideo();
            this.help = true;
            if (this.helpUnseen) {
                this.helpUnseen = false;
                this.$dispatch('wp-help-opened');
            }
            this.restartHelpVideo();
        },
    }"
    @wp-help-labels.window="labels = $event.detail.labels"
>
    <div class="wp-help-panel" x-show="help" x-cloak x-transition id="wp-help-chat-panel" role="dialog" aria-modal="true" aria-labelledby="wp-help-chat-title">
        <div class="wp-help-panel-header">
            <div class="wp-help-panel-headline">
                <div class="wp-help-avatar wp-help-avatar--header">
                    <video
                        x-ref="helpVideo"
                        class="wp-help-avatar__video"
                        src="{{ asset('video/assistant_small.mp4') }}"
                        width="80"
                        height="80"
                        muted
                        loop
                        playsinline
                        preload="auto"
                        :aria-label="labels.avatar_alt"
                    ></video>
                </div>
                <div class="wp-help-panel-title-wrap">
                    <h3 id="wp-help-chat-title" class="wp-help-panel-title" x-text="labels.panel_title">{{ __('help.panel_title') }}</h3>
                    <p class="wp-help-panel-subtitle">
                        <span x-text="labels.welcome">{{ __('help.welcome') }}</span>
                        @if (! $portal && __('help.helpline_number') !== '')
                            <br>
                            {{ __('help.helpline_label') }} {{ __('help.helpline_number') }}
                        @endif
                    </p>
                </div>
            </div>
            <button type="button" class="wp-help-panel-close" @click="help = false" :aria-label="labels.close_fab">&times;</button>
        </div>
        <div class="wp-help-panel-body">
            <div class="wp-help-panel-chat">
                <livewire:components.help-chat :portal="$portal" />
            </div>
        </div>
    </div>
    <button
        type="button"
        class="wp-help-button"
        @click="toggleHelp()"
        @mouseenter="preloadHelpVideo()"
        @focus="preloadHelpVideo()"
        :aria-expanded="help ? 'true' : 'false'"
        aria-controls="wp-help-chat-panel"
        :aria-label="help ? labels.close_fab : labels.open_fab"
    >
        <span class="wp-help-button-avatar" x-show="!help" x-cloak aria-hidden="true">
            <template x-if="!helpFabShowQuestion">
                <img
                    class="wp-help-button-avatar__img"
                    src="{{ asset('images/assistant_small.jpg') }}"
                    alt=""
                    width="80"
                    height="80"
                    decoding="async"
                >
            </template>
            <template x-if="helpFabShowQuestion">
                <video
                    class="wp-help-button-avatar__video"
                    src="{{ asset('video/assistant_question.mp4') }}"
                    width="80"
                    height="80"
                    muted
                    playsinline
                    preload="auto"
                    x-init="
                        setTimeout(() => {
                            $el.currentTime = 0;
                            $el.play().catch(() => {});
                        }, 1000);
                    "
                ></video>
            </template>
        </span>
        @unless ($portal)
            <span class="wp-help-button-dot" x-show="helpUnseen && !help" x-cloak title="{{ __('help.helpdesk_answer') }}"></span>
        @endunless
        <x-wp-icon name="x-mark" class="wp-icon wp-help-button-icon" x-show="help" x-cloak />
    </button>
</div>
