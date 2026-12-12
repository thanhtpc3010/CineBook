import { useEffect, useState } from 'react'
import Icon from '../../components/Icon'
import { useAuth } from '../../auth/auth.context'
import FnbAdmin from './fnb-admin.component'
import { fetchFnbMenu } from '../../core/services/fnb.service'
import './fnb.css'

const price = value => new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND', maximumFractionDigits: 0 }).format(value)
export default function FnbContainer() {
  const { user } = useAuth()
  return user?.isAdmin ? <FnbAdmin /> : <FnbMenu />
}

function FnbMenu() {
  const [menu, setMenu] = useState(null); const [error, setError] = useState(''); const [attempt, setAttempt] = useState(0)
  useEffect(() => { let active = true; fetchFnbMenu().then(data => { if (active) { setMenu(data); setError('') } }).catch(failure => { if (active) setError(failure.message) }); return () => { active = false } }, [attempt])
  if (!menu) return <section className="admin-empty"><Icon name={error ? 'info' : 'food'} size={32} /><h1>{error ? 'Chưa tải được thực đơn' : 'Đang tải thực đơn…'}</h1>{error && <><p>{error}</p><button className="secondary-action" onClick={() => { setError(''); setAttempt(value => value + 1) }}>Thử lại</button></>}</section>
  const sections = [['Bắp rang bơ', menu.items.filter(item => item.category === 'Food')], ['Nước uống', menu.items.filter(item => item.category === 'Drink')]]
  return <div className="fnb-menu"><div className="page-heading"><div><span className="section-eyebrow">CINEBOOK CONCESSIONS</span><h1>Bắp & nước<span className="heading-dot">.</span></h1><p>Thực đơn bắp rang, nước uống và combo tại CineBook.</p></div></div>
    <section className="fnb-section"><h2>Combo</h2>{menu.combos.length ? <div className="fnb-grid">{menu.combos.map(combo => <article className="fnb-card" key={combo.comboid}><div className="fnb-icon"><Icon name="food" size={25} /></div><div><span className="section-eyebrow">COMBO</span><h3>{combo.comboname}</h3><p>{combo.items.map(item => `${item.quantity} × ${item.itemname}`).join(' · ')}</p><strong>{price(combo.price)}</strong></div></article>)}</div> : <p className="fnb-empty">Chưa có combo.</p>}</section>
    {sections.map(([title, items]) => <section className="fnb-section" key={title}><h2>{title}</h2>{items.length ? <div className="fnb-grid">{items.map(item => <article className="fnb-card" key={item.foodid}><div className="fnb-icon"><Icon name="food" size={25} /></div><div><h3>{item.itemname}</h3><strong>{price(item.price)}</strong></div></article>)}</div> : <p className="fnb-empty">Chưa có sản phẩm.</p>}</section>)}
    <p className="catalog-footnote"><Icon name="info" size={14} />Thực đơn đang hiển thị từ database. Chọn món trong luồng đặt vé sẽ được kết nối ở bước tiếp theo.</p>
  </div>
}
