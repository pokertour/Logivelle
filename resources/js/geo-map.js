import {Map, NavigationControl, Popup} from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';

export function mount(container, {mode, rows}, filter, failed) {
    const data = JSON.parse(rows);
    const locations = ['points','heat'].includes(mode);
    const dark = document.documentElement.classList.contains('dark');
    const accent = mode === 'security' ? '#f07460' : '#15ac90';
    const peak = Math.max(...data.map(row => Number(row.hits)), 1);
    const colors = ['match',['get','code']];
    for (const row of data) colors.push(row.code, Math.sqrt(row.hits / peak));
    colors.push(0);
    const land = dark ? '#293746' : '#d3dee9';
    const map = new Map({
        container, attributionControl:false, renderWorldCopies:false, scrollZoom:false,
        bounds:[[-178,-56],[179,80]], fitBoundsOptions:{padding:6}, minZoom:-2,maxZoom:14,
        style:{version:8, sources:{world:{type:'geojson',data:'/world.geojson'}}, layers:[
            {id:'ocean',type:'background',paint:{'background-color':dark?'#101b25':'#eef6fc'}},
            {id:'land',type:'fill',source:'world',paint:{
                'fill-color':locations ? land : ['interpolate',['linear'],colors,0,land,0.12,dark?'#39647a':'#82bdda',1,accent],
                'fill-outline-color':dark?'#131920':'#ffffff'}}
        ]}
    });
    map.addControl(new NavigationControl({showCompass:false}));
    map.on('error', failed);
    const resize = new ResizeObserver(()=>map.resize());
    resize.observe(container);
    const tip = new Popup({closeButton:false,closeOnClick:false});
    map.on('load',()=>{
        if (locations) {
            map.addSource('events',{type:'geojson',cluster:mode==='points',clusterRadius:30,
                clusterProperties:{sum:['+',['get','hits']]},
                data:{type:'FeatureCollection',features:data.map(r=>({type:'Feature',
                    geometry:{type:'Point',coordinates:[Number(r.lng),Number(r.lat)]},
                    properties:{code:r.code,hits:Number(r.hits)}}))}});
            if(mode==='heat') map.addLayer({id:'heat',type:'heatmap',source:'events',paint:{
                'heatmap-radius':36,'heatmap-weight':['sqrt',['/', ['get','hits'],peak]]}});
            map.addLayer({id:'pins',type:'circle',source:'events',paint:{
                'circle-radius':mode==='heat'?5:['interpolate',['linear'],['coalesce',['get','sum'],['get','hits']],0,5,Math.max(2,peak),19],
                'circle-color':accent,'circle-stroke-width':1,'circle-stroke-color':'white','circle-opacity':mode==='heat'?0.15:0.86}});
        }
        const target = locations?'pins':'land';
        map.on('mousemove',target,e=>{
            const p=e.features[0].properties;
            const count=p.sum??p.hits??data.find(r=>r.code===p.code)?.hits;
            if(!count){tip.remove();map.getCanvas().style.cursor='';return;}
            map.getCanvas().style.cursor='pointer';
            tip.setLngLat(e.lngLat).setText([p.code,count].filter(Boolean).join(' · ')).addTo(map);
        });
        map.on('mouseleave',target,()=>{tip.remove();map.getCanvas().style.cursor='';});
        map.on('click',target,async e=>{
            const point=e.features[0], p=point.properties;
            if(p.cluster){
                const zoom=await map.getSource('events').getClusterExpansionZoom(p.cluster_id);
                map.easeTo({center:point.geometry.coordinates,zoom});
            } else if(data.some(r=>r.code===p.code)) filter(p.code);
        });
    });
    return ()=>{resize.disconnect();tip.remove();map.remove();};
}
