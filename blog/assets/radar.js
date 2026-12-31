(() => {
  const modal = document.querySelector('#research')
  if (!modal) return
  const form = modal.querySelector('form')
  const openSearch = () => {
    if (form.elements.confirmDfs) form.elements.confirmDfs.checked = false
    modal.showModal()
    modal.scrollTop = 0
  }
  document.querySelector('#kw-new').onclick = openSearch
  modal.querySelector('.kw-close').onclick = () => modal.close()
  if (form.elements.seed.value || location.hash === '#research') openSearch()

  const box = document.querySelector('.kw-box')
  if (!box) return
  const rows = [...box.querySelectorAll('.kw-row')]
  const [search,intent,action] = box.querySelector('.kw-tools').children
  const [count,back,next] = box.querySelector('.kw-pages').children
  const normalize = s => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'')
  const size = 10
  let filtered, start = 0
  function render() {
    const visible = filtered.slice(start,start+size)
    rows.forEach(row => row.hidden = !visible.includes(row))
    count.textContent = visible.length ? (start+1)+'–'+(start+visible.length)+' de '+filtered.length+' termos' : 'Nenhum termo encontrado'
    back.disabled = start === 0
    next.disabled = start+size >= filtered.length
  }
  function filter() {
    start = 0
    filtered = rows.filter(row =>
      normalize(row.firstElementChild.textContent).includes(normalize(search.value.trim())) &&
      (!intent.value || intent.value === row.dataset.intent) &&
      (!action.value || action.value === row.lastElementChild.textContent))
    render()
  }
  box.querySelector('.kw-tools').oninput = filter
  back.onclick = () => {start -= size; render()}
  next.onclick = () => {start += size; render()}
  filter()
  rows.forEach(row => {
    const side = row.nextElementSibling
    const [prev,forward,close] = side.querySelectorAll('.kw-controls button')
    row.onclick = () => {
      const index = filtered.indexOf(row)
      start = Math.floor(index/size)*size
      render()
      prev.disabled = !index
      forward.disabled = index === filtered.length-1
      row.scrollIntoView({block:'nearest'})
      row.focus({preventScroll:true})
      side.showModal()
      side.scrollTop = 0
    }
    close.onclick = () => side.close()
    prev.onclick = () => { side.close(); filtered[filtered.indexOf(row)-1].click() }
    forward.onclick = () => { side.close(); filtered[filtered.indexOf(row)+1].click() }
    side.querySelector('.kw-vary').onclick = () => {
      form.reset()
      form.elements.seed.value = row.firstElementChild.textContent
      form.elements.seed.dispatchEvent(new Event('input',{bubbles:true}))
      openSearch()
    }
  })
})()

;(() => {
  const bank = document.querySelector('#bank')
  if (!bank) return
  const search = bank.querySelector('#bank-search')
  const cards = [...bank.querySelectorAll('.plan-card')]
  const clean = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim()
  const titles = cards.map(card => clean([...card.querySelectorAll('.bank-topic b, article strong, details summary')].map(el => el.textContent).join(' ')))
  search.parentElement.hidden = false
  function filter() {
    const query = clean(search.value)
    let total = 0
    cards.forEach((card,i) => {
      card.hidden = !titles[i].includes(query)
      if (!card.hidden) total++
    })
    bank.querySelector('#bank-count').textContent = !cards.length ? '' : !total ? 'Nenhum tema encontrado.' : total===1 ? '1 tema' : total+' temas'
  }
  search.oninput = filter
  filter()
  function reveal() {
    const card = cards.find(el => '#'+el.id === location.hash)
    if (!card) return
    search.value = ''
    filter()
    card.open = true
    card.scrollIntoView({block:'start'})
  }
  window.addEventListener('hashchange',reveal)
  reveal()
})()
