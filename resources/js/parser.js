// Derive a template from a complete logfmt line. Never run user PCRE in the browser.
const aliases = new Map([
    ['time','timestamp'], ['timestamp','timestamp'], ['ts','timestamp'],
    ['level','level'], ['severity','level'], ['msg','message'], ['message','message'],
    ['env','environment'], ['environment','environment']
])

export function pairs(source) {
    const token = /([a-zA-Z_][\w.-]*)=("(?:[^"\\]|\\.)*"|[^\s"]+)(?=\s|$)/y
    const values = []
    let cursor = 0
    while (cursor < source.length) {
        if (/\s/.test(source[cursor])) { cursor++; continue }
        token.lastIndex = cursor
        const part = token.exec(source)
        if (!part || values.length >= 40) return []
        const quoted = part[2].startsWith('"')
        cursor = token.lastIndex
        values.push({start:cursor-part[2].length+Number(quoted), end:cursor-Number(quoted),
            field:aliases.get(part[1].toLowerCase()), quoted})
    }
    return values
}

export function draft(source, ranges) {
    if (!ranges.length) return ''
    const quote = value => value.replace(/[\\^$.*+?()[\]{}|]/g, '\\$&')
    const types = {
        timestamp: '.+?', level: '[a-zA-Z]+', environment: '[\\w.-]+',
        ip: '[a-fA-F0-9:.]+', status: '\\d{3}', duration: '[\\d.]+',
        url: '\\S+?', message: '.+?', ignore: '.+?'
    }
    const tokens = pairs(source)
    const spans = [...ranges]
    for (const token of tokens) {
        if (!ranges.some(r => r.start < token.end && r.end > token.start))
            spans.push({...token,field:'ignore'})
    }
    let pattern = '^', cursor = 0
    for (const {start, end, field} of spans.sort((a,b) => a.start-b.start)) {
        const gap = source.slice(cursor,start)
        pattern += tokens.length ? quote(gap).replace(/\s+/g,'\\s+') : quote(gap)
        const token = tokens.find(t => t.start === start && t.end === end)
        const body = token ? (token.quoted ? String.raw`(?:[^"\\]++|\\.)*+` : '\\S+')
            : Object.hasOwn(types,field) ? types[field] : '.+?'
        pattern += field === 'ignore' ? body : '(?<' + field + '>' + body + ')'
        cursor = end
    }
    return pattern + quote(source.slice(cursor)) + '$'
}

window.parserDraft = draft
window.parserWorkbench = () => ({
    field: 'message', custom: '', source: '', ranges: [], row: 0, search: '',
    line() {
        const text = this.$wire.sample
        return this.$wire.definition.multiline ? text : text.split('\n')[0]
    },
    changed() {
        this.row = 0
        if (this.source !== this.line()) this.ranges = []
    },
    suggested() {
        const seen = new Set()
        return pairs(this.line()).filter(t => t.field && t.end > t.start && !seen.has(t.field) && seen.add(t.field))
    },
    detect() {
        const fields = this.suggested()
        if (!fields.some(r => r.field === 'message')) return
        this.source = this.line()
        this.ranges = fields
        this.generate()
    },
    build() {
        const input = this.$refs.sample
        const source = this.$wire.definition.multiline ? input.value : input.value.split('\n')[0]
        if (source !== this.source) this.ranges = []
        this.source = source
        let start = input.selectionStart, end = input.selectionEnd
        const field = this.field === 'custom' ? this.custom : this.field
        const tokens = pairs(source)
        // Accept a whole quoted value or a key=value selection as well as its contents.
        for (const t of tokens) {
            if (start <= t.start && end >= t.end && end <= t.end+Number(t.quoted)
                && /^(?:[\w.-]+=)?"?$/.test(source.slice(start,t.start))) {
                start=t.start; end=t.end; break
            }
        }
        const rest = this.ranges.filter(r => !(r.start === start && r.end === end))
        if (end > source.length || start === end || !/^[a-zA-Z][a-zA-Z0-9_]{0,30}$/.test(field)
            || rest.some(r => (field !== 'ignore' && r.field === field) || (start < r.end && end > r.start))) {
            this.$dispatch('toast', {type:'error', message:input.dataset.invalid})
            return
        }
        this.ranges = [...rest,{start,end,field}]
        this.generate()
    },
    generate() {
        this.$wire.definition.kind = 'regex'
        const time = this.ranges.find(t => t.field === 'timestamp')
        if (time && this.$wire.definition.date_format === 'Y-m-d H:i:s'
            && /^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(Z|[+-]\d\d:\d\d)$/.test(this.source.slice(time.start,time.end)))
            this.$wire.definition.date_format = 'Y-m-d\\TH:i:sP'
        this.$wire.$set('definition.pattern', draft(this.source, this.ranges))
    },
    async load(file) {
        if (!file) return
        if (file.size > 65536) return this.$dispatch('toast',{type:'error', message:this.$refs.sample.dataset.limit})
        this.$wire.$set('sample', (await file.text()).replace(/\r\n?/g, '\n'))
    }
})
