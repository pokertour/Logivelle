// The server refreshes the inventory. Keep each agent's filters local to its panel.
export const sourceCatalog = () => ({
    q: '', hidden: false, filter: '', page: 1, size: 8, rows: [],
    source: '', kind: '', label: '', target: 'new', preset: 'auto',
    init() {
        this.reload()
        this.$watch('page', () => {
            if (this.$root.getBoundingClientRect().top < 0) {
                this.$root.scrollIntoView({block: 'start'})
            }
        })
        for (const key of ['q', 'hidden', 'filter', 'size']) {
            this.$watch(key, () => { this.page = 1 })
        }
    },
    reload() {
        const rows = JSON.parse(this.$root.dataset.inventory)
        this.rows = rows.map(row => ({
            ...row,
            search: [row.source, row.name, row.kind, row.info].join(' ').toLowerCase()
        }))
        if (this.filter && !this.kinds.includes(this.filter)) this.filter = ''
        this.page = Math.min(this.page, this.pages)
    },
    get pool() { return this.rows.filter(row => row.ignored === this.hidden) },
    get kinds() { return [...new Set(this.pool.map(row => row.kind))].sort() },
    get results() {
        const terms = this.q.toLowerCase().trim().split(/\s+/)
        return this.pool.filter(row => (!this.filter || row.kind === this.filter)
            && terms.every(term => row.search.includes(term)))
    },
    get pages() { return Math.max(1, Math.ceil(this.results.length / this.size)) },
    get offset() { return (this.page - 1) * this.size },
    get visible() { return this.results.slice(this.offset, this.offset + this.size) },
    resetFilters() { this.q = ''; this.filter = ''; this.page = 1 },
    switchTab(ignored) { this.hidden = ignored; this.resetFilters() },
    assignSource(row) {
        this.$refs.assign.querySelector('form').reset()
        this.source = row.source
        this.kind = row.kind
        this.label = row.name.slice(0, 80)
        this.target = 'new'
        this.preset = row.kind === 'journald' ? 'syslog'
            : /nginx.*access/i.test(row.name) ? 'nginx'
            : /apache.*access/i.test(row.name) ? 'apache'
            : /laravel/i.test(row.name) ? 'laravel' : 'auto'
        this.$refs.assign.showModal()
    },
})
