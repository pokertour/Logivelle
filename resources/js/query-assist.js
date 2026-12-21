export function complete(query, fields) {
    const token = query.match(/-?[\w.-]*(?:[:=~]"?[^"\s]*)?$/u)?.[0] ?? '';
    const prefix = query.slice(0, query.length - token.length);
    const match = token.match(/^(-?)([\w.-]*)([:=~]?)(.*)$/);
    if (!match || prefix.endsWith('"') || (prefix && !/\s$/.test(prefix))) return [];
    const [, sign, key, op, fragment] = match;
    if (op) {
        const part = fragment.replace(/^"/, '').toLowerCase();
        return (Object.hasOwn(fields,key) ? fields[key] : []).filter(v => v.toLowerCase().includes(part))
            .map(v => ({label:v, text:prefix + sign + key + op + JSON.stringify(v) + ' ', field:false}));
    }
    const names = new Set([...Object.keys(fields),'level','status','stream','release','env','request_id','category','parse_state','message']);
    return [...names].filter(k => k.startsWith(key)).slice(0,10)
        .map(k => ({label:k, text:prefix + sign + k + ':',field:true}));
}

export function queryAssist() {
    return {
        fields:{}, options:[], active:-1, shown:false,
        async load() {
            this.shown=true;
            this.update();
            this.fields=await this.$wire.completions();
            this.update();
        },
        update() {
            this.options=complete(this.$refs.query.value,this.fields);
            this.active=-1;
        },
        move(step) {
            if (!this.options.length) return;
            this.shown=true;
            this.active=(this.active+step+this.options.length)%this.options.length;
            this.$nextTick(()=>this.$refs.matches.children[this.active]?.scrollIntoView({block:'nearest'}));
        },
        accept(option) {
            const input=this.$refs.query;
            if (option) {
                input.value=option.text;
                input.dispatchEvent(new Event('input',{bubbles:true}));
                input.focus();
                this.update();
                if (option.field) return;
            }
            this.shown=false;
            this.active=-1;
            this.$wire.rememberQuery(input.value);
        }
    };
}
