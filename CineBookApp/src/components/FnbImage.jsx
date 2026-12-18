import { useState } from 'react'
import popcorn from '../assets/fnb/popcorn.webp'
import caramel from '../assets/fnb/caramel.webp'
import cheese from '../assets/fnb/cheese.webp'
import cola from '../assets/fnb/cola.webp'
import citrus from '../assets/fnb/citrus.webp'
import lemon from '../assets/fnb/lemon.webp'
import tea from '../assets/fnb/tea.webp'
import water from '../assets/fnb/water.webp'
import comboOne from '../assets/fnb/combo-one.webp'
import comboTwo from '../assets/fnb/combo-two.webp'
import './FnbImage.css'

const normalize = value => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').toLowerCase()

function illustration(product, combo) {
  const name = normalize(product.itemname || product.comboname || product.name)
  if (combo || product.type === 'combo' || product.comboname) {
    const drinks = (product.items || []).reduce((total, item) => total + (/nuoc|coca|cola|pepsi|sprite|7up|fanta|tra\b/.test(normalize(item.itemname)) ? Number(item.quantity) || 0 : 0), 0)
    return drinks >= 2 || /2\s*(ly|nuoc|coca|pepsi)/.test(name) ? comboTwo : comboOne
  }
  if (/caramel/.test(name)) return caramel
  if (/pho mai|cheese/.test(name)) return cheese
  if (product.category === 'Food' || /bap|popcorn/.test(name)) return popcorn
  if (/suoi|khoang|mineral|water/.test(name)) return water
  if (/tra\b|tea/.test(name)) return tea
  if (/fanta|cam\b|orange/.test(name)) return citrus
  if (/sprite|7\s*up|chanh|lemon/.test(name)) return lemon
  return product.category === 'Drink' || /cola|coca|pepsi/.test(name) ? cola : popcorn
}

export default function FnbImage({ product, combo = false, className = '' }) {
  const [failedSource, setFailedSource] = useState('')
  const fallback = illustration(product, combo)
  const custom = product.imageurl?.trim()
  const source = custom && custom !== failedSource ? custom : fallback
  const name = product.itemname || product.comboname || product.name || 'bắp nước'
  return <div className={`fnb-product-image ${className}`}><img src={source} alt={`Hình minh họa ${name}`} width="768" height="768" loading="lazy" decoding="async" onError={() => { if (source !== fallback) setFailedSource(source) }} /></div>
}
