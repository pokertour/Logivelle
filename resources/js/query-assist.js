export function complete(query, fields, caret = query.length) {
    // Whitespace inside quoted values belongs to the same token.
    let start = caret, end = caret;
    for (const token of query.matchAll(/(?:[^\s"]|"(?:[^"\\]|\\.)*"?)+/gu)) {
        if (token.index > caret) break;
        if (token.index + token[0].length >= caret) {
            start = token.index;
            end = start + token[0].length;
            break;
        }
    }
    const match = query.slice(start, caret).match(/^(-?)([\w.-]*)(:>=|:<=|:>|:<|>=|<=|!=|:|=|>|<|~)?(.*)$/u);
    if (!match) return [];
    const [, sign, key, op, fragment] = match;
    const prefix = query.slice(0,start) + sign;
    const suffix = query.slice(end);
    function option(label, replacement, field) {
        const before = prefix + replacement;
        return {label, field, text:before + suffix, caret:before.length};
    }
    if (op) {
        const numeric = /[<>]/.test(op);
        const part = fragment.replace(/^"/, '').replace(/\\(["\\])/g,'$1').toLowerCase();
        return (Object.hasOwn(fields,key) ? fields[key] : [])
            .filter(v => v.toLowerCase().includes(part) && (!numeric || /^-?\d{1,20}(?:\.\d{1,8})?$/.test(v)))
            .map(v => option(v,key + op + (numeric ? v : JSON.stringify(v)) + (suffix ? '' : ' '),false));
    }
    if (fragment) return [];
    const names = new Set([...Object.keys(fields),'level','status','stream','release','env','request_id','category','parse_state','message','state','bytes','id','ip','user','environment','http_status']);
    const rest = query.slice(caret,end).replace(/^[\w.-]*/,'');
    return [...names].filter(k => k.startsWith(key) || k.includes('.'+key)).slice(0,10)
        .map(k => option(k,k + (rest || ':'),true));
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
            this.options=complete(this.$refs.query.value,this.fields,this.$refs.query.selectionStart);
            this.active=-1;
        },
        move(step) {
            if (!this.options.length) return;
            this.shown=true;
            this.active=this.active===-1 && step<0 ? this.options.length-1 : (this.active+step+this.options.length)%this.options.length;
            this.$nextTick(()=>this.$refs.matches.querySelectorAll("button")[this.active]?.scrollIntoView({block:'nearest'}));
        },
        accept(option) {
            const input=this.$refs.query;
            if (option) {
                input.value=option.text;
                input.setSelectionRange(option.caret,option.caret);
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
