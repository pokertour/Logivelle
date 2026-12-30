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
  english:'Compare trends, open the activity calendar and group consecutive logs.',
  pulse:'Follow the busiest streams, recent agents and errors over the last minute.',
  inspector:'Inspect a single event while keeping your place in the results.',
  intelligence:"Compare seven days of activity and isolate the first linked error by correlation ID.",
  insights:'Spot recurring errors and compare the impact of a deployment.',
  waves:"Stage updates by group, wave and UTC window. Check buffer peaks before proceeding.",
  quick:"Find applications, pin shortcuts or search logs with Ctrl K or Cmd K.",
  investigation:"Review possible HTTP scans, suspicious logins and local IP risk signals.",
  privacy:"Preview pseudonyms and choose which event details AI clients can access.",
  board:'Rotate favorite dashboards and compare metrics with the previous period.',
  reports:'Compare complete periods, export a PDF or schedule a personal summary.',
  neighbors:'Follow a retry and timeout in reception order while keeping the original search open.',
  studio:'Filter checkout errors by application and stream. Switching applications clears incompatible stream filters.',
  routing:'Test a mixed Docker log sample and change which rule takes priority.',
  streams:'Choose a stream and test its parser on the latest 100 text events before applying changes.',
  parser:'Search recent logs, map key-value fields and verify highlighted captures on multiple samples.',
  health:'Track local disk capacity, pending alerts and scheduler health.',
  rules:'Group incidents, schedule maintenance and test rules against retained logs.',
  resolution:'Check the counts for all filtered pages and the entire application. Resolve active incidents without deleting logs.',
  groups:'Select applications for invitations and search members and roles in the group editor. Custom OpenID Connect scopes are separate from Logivelle permissions.',
  deliveries:'Set quiet hours and inspect the last 50 personal delivery attempts.',
  storage:'Review stored bytes by codec and optionally convert existing archives.',
  volumes:'Search five compressed blocks at a time and inspect the matching events.',
  transfer:"Copy stream settings and restore a verified SQLite snapshot to a new file.",
  agents:'Check permissions, parser suggestions and line metadata before linking a source.'
}
const buttons = document.querySelectorAll('.views button')
const screenLink = document.querySelector('#screen')
const mobile = window.matchMedia('(max-width: 600px)')
const updateLink = () => {
  const { image } = document.querySelector('.views button[aria-pressed=true]').dataset
  screenLink.href = 'assets/' + image + (mobile.matches ? '-mobile' : '') + '.png?v=0511b'
}
mobile.addEventListener('change', updateLink)
updateLink()
for (const button of buttons) button.addEventListener('click', () => {
  for (const other of buttons) other.setAttribute('aria-pressed',String(other===button))
  const {image,alt} = button.dataset
  updateLink()
  screenLink.querySelector('source').srcset = 'assets/'+image+'-mobile.png?v=0511b'
  const img = screenLink.querySelector('img')
  img.src = 'assets/'+image+'.png?v=0511b'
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
