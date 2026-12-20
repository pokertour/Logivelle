const wave = document.querySelector('#signal')
for (let i=0; i<29; i++) {
  const path = document.createElementNS('http://www.w3.org/2000/svg','path')
  const d = i*6
  path.setAttribute('d','M-10 '+(90+d)+' C140 '+(20+d*2.7)+' 245 '+(475-d*1.9)+' 560 250 S1130 250 1210 240 C1380 '+(270-d*1.9)+' 1480 '+(30+d*2.8)+' 1610 '+(180+d))
  path.setAttribute('fill','none')
  path.setAttribute('stroke', i%6===0 ? '#6debc777' : '#9873ff78')
  wave.append(path)
}
const captions = {
  english:'Filter by application, stream, severity and time range.',
  inspector:'Inspect a single event while keeping your place in the results.',
  agents:'Check agent versions, connections and queued logs by host.'
}
const buttons = document.querySelectorAll('.views button')
const screenLink = document.querySelector('#screen')
for (const button of buttons) button.addEventListener('click', () => {
  for (const other of buttons) other.setAttribute('aria-pressed',String(other===button))
  const {image,alt} = button.dataset
  screenLink.href = 'assets/'+image+'.png'
  const img = screenLink.querySelector('img')
  img.src = screenLink.href
  img.alt = alt
  document.querySelector('#caption').textContent = captions[image]
})
const copy = document.querySelector('#copy')
copy.addEventListener('click',async () => {
  const code = document.querySelector('#commands')
  try {
    await navigator.clipboard.writeText(code.textContent)
    copy.textContent='Copied ✓'
  } catch {
    const range=document.createRange()
    range.selectNodeContents(code)
    const selection=window.getSelection()
    selection.removeAllRanges()
    selection.addRange(range)
    copy.textContent='Copy selection manually'
  }
  setTimeout(()=>copy.textContent='Copy commands',3000)
})
