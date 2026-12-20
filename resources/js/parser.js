// Only build a PCRE string here. All matching happens in the bounded server parser.
window.parserDraft = (source, ranges) => {
    const quote = value => value.replace(/[\\^$.*+?()[\]{}|]/g, '\\$&')
    const types = {
        timestamp: '.+?', level: '[a-zA-Z]+', environment: '[\\w.-]+',
        ip: '[a-fA-F0-9:.]+', status: '\\d{3}', duration: '[\\d.]+',
        url: '\\S+?', message: '.+?', ignore: '.+?'
    }
    let pattern = '^', cursor = 0
    for (const {start, end, field} of ranges) {
        pattern += quote(source.slice(cursor, start))
        pattern += field === 'ignore' ? '.+?' : '(?<' + field + '>' + (Object.hasOwn(types, field) ? types[field] : '.+?') + ')'
        cursor = end
    }
    return pattern + quote(source.slice(cursor)) + '$'
}

window.parserWorkbench = () => ({
    field: 'message', custom: '', source: '', ranges: [], row: 0,
    build() {
        const input = this.$refs.sample
        const source = this.$wire.definition.multiline ? input.value : input.value.split('\n')[0]
        if (source !== this.source) this.ranges = []
        this.source = source
        const start = input.selectionStart, end = input.selectionEnd
        const field = this.field === 'custom' ? this.custom : this.field
        if (end > source.length || start === end || !/^[a-zA-Z][a-zA-Z0-9_]{0,30}$/.test(field)
            || this.ranges.some(r => (field !== 'ignore' && r.field === field) || (start < r.end && end > r.start))) {
            this.$dispatch('toast', {type:'error', message:input.dataset.invalid})
            return
        }
        this.ranges.push({start, end, field})
        this.generate()
    },
    generate() {
        this.$wire.definition.kind = 'regex'
        this.$wire.$set('definition.pattern', window.parserDraft(this.source, [...this.ranges].sort((a,b) => a.start-b.start)))
    },
    async load(file) {
        if (!file) return
        if (file.size > 65536) return this.$dispatch('toast',{type:'error', message:this.$refs.sample.dataset.limit})
        this.$wire.$set('sample', (await file.text()).replace(/\r\n?/g, '\n'))
    }
})
