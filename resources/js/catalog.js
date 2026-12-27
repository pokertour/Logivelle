// The server refreshes the inventory. Keep each agent's filters local to its panel.
export const sourceCatalog = () => ({
    q: '', hidden: false, filter: '', page: 1, size: 8, rows: [],
    source: '', kind: '', label: '', target: 'new', preset: 'auto',
    sample:null, checking:false, attempt:0, suggested:'', project:'',
    async inspect() {
        const run=++this.attempt
        const send=async body=>{
            const response=await fetch(this.$root.dataset.preview,{
                method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json',
                'X-CSRF-TOKEN':this.$refs.assign.querySelector('[name=_token]').value},body:JSON.stringify(body)
            })
            if(!response.ok) throw new Error()
            return response.json()
        }
        this.checking=true
        this.sample=null
        try {
            const {ticket}=await send({source:this.source})
            for(let i=0;i<32;i++){
                await new Promise(resolve=>setTimeout(resolve,3000))
                if(run!==this.attempt || !this.$refs.assign.open)return
                const data=await send({ticket})
                if(run!==this.attempt)return
                if(data.status!=='pending'){
                    this.sample=data
                    return
                }
            }
            throw new Error()
        }catch{
            if(run===this.attempt)this.sample={status:'unavailable'}
        }finally{
            if(run===this.attempt)this.checking=false
        }
    },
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
        this.attempt++
        this.checking=false
        this.sample=null
        this.source = row.source
        this.kind = row.kind
        this.label = row.name.slice(0, 80)
        this.target = 'new'
        const image=(row.image||'').split('@')[0].split('/').pop().split(':')[0].toLowerCase()
        const projects=Array.from(this.$refs.assign.querySelector('[name=project]').options).filter(o=>o.value)
        const match=projects.filter(o=>[row.project,image].filter(Boolean).some(value=>value.toLowerCase()===o.textContent.trim().toLowerCase()))
        this.project=match.length===1?match[0].value:''
        const presets={nginx:'nginx','nginx-unprivileged':'nginx',httpd:'apache',apache:'apache',laravel:'laravel',node:'node',python:'python',php:'php'}
        this.preset=row.kind==='journald'?'syslog':row.kind==='docker' && Object.hasOwn(presets,image)?presets[image]
            : /nginx.*access/i.test(row.name) ? 'nginx'
            : /apache.*access/i.test(row.name) ? 'apache'
            : /laravel/i.test(row.name) ? 'laravel' : /\.jsonl$/i.test(row.name)?'json':'auto'
        this.suggested=this.preset
        this.$refs.assign.showModal()
    },
})
