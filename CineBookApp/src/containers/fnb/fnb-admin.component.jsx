import { useEffect, useRef, useState } from 'react'
import Icon from '../../components/Icon'
import FnbImage from '../../components/FnbImage'
import { fnbAdminService } from '../../core/services/fnb.service'

const money = value => new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND', maximumFractionDigits: 0 }).format(value)
const nameOf = (type, row) => type === 'items' ? row.itemname : row.comboname
const idOf = (type, row) => type === 'items' ? row.foodid : row.comboid

export default function FnbAdmin() {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [editor, setEditor] = useState(null)
  const [busy, setBusy] = useState(false)
  async function load() { try { setError(''); setData(await fnbAdminService.list()) } catch (e) { setError(e.message) } }
  useEffect(() => { load() }, [])
  async function save(values) {
    setBusy(true); setError('')
    try { setData(editor.row ? await fnbAdminService.update(editor.type, idOf(editor.type, editor.row), values) : await fnbAdminService.create(editor.type, values)); setEditor(null) } catch (e) { setError(e.message) } finally { setBusy(false) }
  }
  async function remove(type, row) {
    if (!window.confirm(`Xóa ${nameOf(type, row)}?`)) return
    setBusy(true); setError('')
    try { setData(await fnbAdminService.remove(type, idOf(type, row))) } catch (e) { setError(e.message) } finally { setBusy(false) }
  }
  if (!data) return <section className="admin-empty"><h1>{error || 'Đang tải thực đơn…'}</h1>{error && <button className="secondary-action" onClick={load}>Thử lại</button>}</section>
  return <div className="fnb-menu">
    <div className="page-heading"><div><span className="section-eyebrow">QUẢN TRỊ THỰC ĐƠN</span><h1>Bắp & nước<span className="heading-dot">.</span></h1><p>Quản lý món, thức uống và combo bán trong hệ thống.</p></div></div>
    {error && !editor && <p className="admin-alert" role="alert">{error}</p>}
    {['items', 'combos'].map(type => <section className="catalog-panel fnb-admin-section" key={type}><div className="catalog-heading"><div><h2>{type === 'items' ? 'Món và thức uống' : 'Combo'}</h2><p>{data[type].length} sản phẩm</p></div><button className="admin-primary" disabled={busy} onClick={() => { setError(''); setEditor({ type, row: null }) }}><Icon name="plus" size={16} />{type === 'items' ? 'Thêm món' : 'Thêm combo'}</button></div>
      <div className="table-scroll"><table className="catalog-table"><thead><tr><th>Tên</th><th>{type === 'items' ? 'Loại' : 'Thành phần'}</th><th>Giá</th><th>Trạng thái</th><th>Thao tác</th></tr></thead><tbody>{data[type].map(row => <tr key={idOf(type, row)}><td><div className="fnb-admin-product"><FnbImage product={row} combo={type === 'combos'} /><strong>{nameOf(type, row)}</strong></div></td><td>{type === 'items' ? (row.category === 'Food' ? 'Bắp / đồ ăn' : 'Nước uống') : row.items.map(item => `${item.quantity} × ${item.itemname}`).join(', ')}</td><td>{money(row.price)}</td><td><span className={`status-badge ${row.isactive ? 'live' : 'paused'}`}>{row.isactive ? 'Hoạt động' : 'Ngừng bán'}</span></td><td><button className="icon-button" aria-label={`Sửa ${nameOf(type, row)}`} disabled={busy} onClick={() => { setError(''); setEditor({ type, row }) }}><Icon name="edit" size={16} /></button><button className="icon-button delete-button" aria-label={`Xóa ${nameOf(type, row)}`} disabled={busy} onClick={() => remove(type, row)}><Icon name="trash" size={16} /></button></td></tr>)}</tbody></table>{!data[type].length && <div className="table-empty">Chưa có sản phẩm.</div>}</div>
    </section>)}
    {editor && <Editor key={`${editor.type}-${editor.row ? idOf(editor.type, editor.row) : 'new'}`} {...editor} foods={data.items} busy={busy} error={error} onSave={save} onClose={() => { setEditor(null); setError('') }} />}
  </div>
}

function Editor({ type, row, foods, busy, error, onSave, onClose }) {
  const dialog = useRef(null)
  const [values, setValues] = useState({ name: row ? nameOf(type, row) : '', category: row?.category || 'Food', price: row?.price ?? '', imageurl: row?.imageurl || '', isactive: row ? Boolean(row.isactive) : true, items: row?.items?.map(item => ({ foodid: Number(item.foodid), quantity: Number(item.quantity) })) || [] })
  useEffect(() => { const node = dialog.current; node.showModal(); return () => node.close() }, [])
  const change = (key, value) => setValues(previous => ({ ...previous, [key]: value }))
  function changeFood(id, quantity) { setValues(previous => ({ ...previous, items: quantity > 0 ? [...previous.items.filter(item => item.foodid !== id), { foodid: id, quantity }] : previous.items.filter(item => item.foodid !== id) })) }
  function submit(event) {
    event.preventDefault()
    const common = { price: values.price, imageurl: values.imageurl || null, isactive: values.isactive }
    onSave(type === 'items' ? { ...common, itemname: values.name, category: values.category } : { ...common, comboname: values.name, items: values.items })
  }
  return <dialog ref={dialog} className="catalog-dialog" aria-labelledby="fnb-title" onCancel={event => { event.preventDefault(); if (!busy) onClose() }}><form onSubmit={submit}><header className="dialog-header"><h2 id="fnb-title">{row ? 'Chỉnh sửa' : 'Thêm mới'} {type === 'items' ? 'món' : 'combo'}</h2><button type="button" className="icon-button" onClick={onClose} disabled={busy} aria-label="Đóng"><Icon name="close" /></button></header><div className="dialog-fields">
    <div className="catalog-field"><label htmlFor="fnb-name">Tên *</label><input id="fnb-name" required maxLength={150} value={values.name} onChange={e => change('name', e.target.value)} /></div>
    {type === 'items' && <div className="catalog-field"><label htmlFor="fnb-category">Loại *</label><select id="fnb-category" value={values.category} onChange={e => change('category', e.target.value)}><option value="Food">Bắp / đồ ăn</option><option value="Drink">Nước uống</option></select></div>}
    <div className="catalog-field"><label htmlFor="fnb-price">Giá (VND) *</label><input id="fnb-price" type="number" min="0" max="9999999999.99" step="0.01" required value={values.price} onChange={e => change('price', e.target.value)} /></div>
    <div className="catalog-field"><label htmlFor="fnb-image">Đường dẫn hình ảnh</label><input id="fnb-image" type="url" placeholder="https://…" maxLength={2048} value={values.imageurl} onChange={e => change('imageurl', e.target.value)} /><small>Để trống để dùng ảnh minh họa có sẵn. Ảnh lỗi sẽ được thay bằng ảnh mặc định.</small><FnbImage className="fnb-editor-preview" combo={type === 'combos'} product={{ ...values, items: values.items.map(item => ({ ...item, itemname: foods.find(food => Number(food.foodid) === item.foodid)?.itemname })) }} /></div>
    <label><input type="checkbox" checked={values.isactive} onChange={e => change('isactive', e.target.checked)} /> Đang bán</label>
    {type === 'combos' && <fieldset className="fnb-ingredients"><legend>Thành phần combo * (số lượng lớn hơn 0)</legend>{foods.map(food => <label key={food.foodid}><span>{food.itemname}{!food.isactive && ' (ngừng bán)'}</span><input type="number" min="0" max="100" step="1" aria-label={`Số lượng ${food.itemname}`} value={values.items.find(item => item.foodid === Number(food.foodid))?.quantity || 0} onChange={e => changeFood(Number(food.foodid), Number(e.target.value))} /></label>)}</fieldset>}
    {error && <p className="catalog-field-error" role="alert">{error}</p>}
    </div><footer className="dialog-actions"><button type="button" className="secondary-action" onClick={onClose} disabled={busy}>Hủy</button><button className="admin-primary" disabled={busy}>{busy ? 'Đang lưu…' : 'Lưu'}</button></footer></form></dialog>
}
