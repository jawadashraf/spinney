<div
    x-data="{
        timer: null,
        check() {
            if (! document.hidden) {
                $wire.checkForTransfers()
            }
        },
        init() {
            this.timer = setInterval(() => this.check(), {{ \App\Livewire\App\Reception\IncomingReceptionCallPrompt::POLL_SECONDS * 1000 }})
        },
        destroy() {
            clearInterval(this.timer)
        },
    }"
    x-on:visibilitychange.document="check()"
></div>
