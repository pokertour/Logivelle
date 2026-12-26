window.lvScreen = async node => {
    if (document.fullscreenElement) return document.exitFullscreen()
    if (!node.classList.contains('lv-expanded') && node.requestFullscreen) {
        try { await node.requestFullscreen(); return } catch {}
    }
    node.classList.toggle('lv-expanded')
    window.dispatchEvent(new Event('resize'))
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') document.querySelectorAll('.lv-expanded').forEach(el => el.classList.remove('lv-expanded'))
})
window.lvAppearance = id => ({
    menu:false, prefs:{skin:'',accent:'',density:'normal',size:'14',compact:false,still:false,stars:[],icons:{}},
    init(){
        const key='lv-style-'+id
        try { Object.assign(this.prefs,JSON.parse(localStorage.getItem(key)||'{}')) } catch {}
        const apply = () => {
            const p=this.prefs, root=document.documentElement
            for(const k of ['skin','density','size','accent','compact','still']) root.dataset[k]=String(p[k])
            try {localStorage.setItem(key,JSON.stringify(p))} catch {}
        }
        apply()
        this.$watch('prefs',apply)
    },
    star(id){
        const p=this.prefs
        p.stars=p.stars.includes(id)?p.stars.filter(n=>n!==id):[...p.stars,id]
    },
    icon(id){
        const choices=['','◆','✦','⌘','◉','⬡','▲']
        this.prefs.icons[id]=choices[(choices.indexOf(this.prefs.icons[id]||'')+1)%choices.length]
    }
})
window.lvTree=(el,source)=>{
    if(el.childElementCount)return
    const render=(parent,obj)=>{
        for(const [key,value] of Object.entries(obj)){
            const group=value!==null && typeof value==='object'
            const row=document.createElement(group?'details':'div')
            const title=document.createElement(group?'summary':'b')
            title.textContent=key+(group?' ['+Object.keys(value).length+']':' ')
            row.append(title)
            if(group) row.addEventListener('toggle',()=>render(row,value),{once:true})
            else row.append(document.createTextNode(JSON.stringify(value)))
            parent.append(row)
        }
    }
    render(el,JSON.parse(source))
}
