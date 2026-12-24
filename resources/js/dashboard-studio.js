window.dashboardStudio = () => ({
    panel: '', drag: null, full: false, tools: false,
    tv: false, ready: false, paused: false, busy: false, timer: null, seconds: 30,
    async advance() {
        if (this.busy || !this.tv) return
        this.busy = true
        try {
            await this.$wire.nextScreen()
            if (!this.tv) await this.$wire.stopScreens()
            else if (!this.$wire.beforeTv) this.leave()
            else { this.ready = true; this.$root.scrollTop = 0 }
        } finally {
            this.busy = false
        }
    },
    restart() {
        clearInterval(this.timer)
        this.timer = setInterval(() => {
            if (!this.paused && !document.hidden) this.advance()
        }, this.seconds * 1000)
    },
    start() {
        this.panel = ''
        this.ready = false
        this.tv = this.full = true
        this.paused = false
        if (!document.fullscreenElement) this.$root.requestFullscreen?.().catch(() => {})
        this.advance()
        this.restart()
    },
    leave() {
        clearInterval(this.timer)
        if (this.tv && !this.busy) this.$wire.stopScreens()
        this.tv = this.full = false
        if (document.fullscreenElement === this.$root) document.exitFullscreen().catch(() => {})
    },
    destroy() { clearInterval(this.timer) },
})
