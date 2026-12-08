import { useEffect, useRef, useState } from 'react'
import Icon from '../../components/Icon'
import { useAuth } from '../../auth/auth.context'
import { usersService } from '../../core/services/users.service'

export default function UsersContainer() {
  const { user: currentUser } = useAuth()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [search, setSearch] = useState('')
  const [editor, setEditor] = useState(null)
  const [target, setTarget] = useState(null)
  const [busy, setBusy] = useState(false)
  function load() { setError(''); usersService.list().then(setData).catch(failure => setError(failure.message)) }
  useEffect(() => { let active = true; usersService.list().then(result => { if (active) setData(result) }).catch(failure => { if (active) setError(failure.message) }); return () => { active = false } }, [])
  async function save(values) { setBusy(true); setError(''); try { setData(editor.row ? await usersService.update(editor.row.userid, values) : await usersService.create(values)); setEditor(null) } catch (failure) { setError(failure.message) } finally { setBusy(false) } }
  async function remove() { setBusy(true); setError(''); try { setData(await usersService.remove(target.userid)); setTarget(null) } catch (failure) { setError(failure.message) } finally { setBusy(false) } }
  if (!data) return <section className="admin-empty"><h1>{error ? 'Không tải được người dùng' : 'Đang tải người dùng…'}</h1>{error && <><p>{error}</p><button className="secondary-action" onClick={load}>Thử lại</button></>}</section>
  const rows = data.users.filter(row => `${row.fullname} ${row.email} ${row.phonenumber || ''}`.toLocaleLowerCase('vi').includes(search.toLocaleLowerCase('vi').trim()))
  return <>
    <div className="page-heading"><div><span className="section-eyebrow">QUẢN TRỊ TÀI KHOẢN</span><h1>Người dùng & quyền<span className="heading-dot">.</span></h1><p>Quản lý tài khoản và vai trò admin hoặc khách hàng.</p></div><button className="admin-primary" onClick={() => { setError(''); setEditor({ row: null }) }}><Icon name="plus" size={16} />Thêm người dùng</button></div>
    <div className="local-banner"><Icon name="info" size={17} /><span>Admin được quản lý Master Data và người dùng. Khách hàng không có quyền truy cập các module này.</span></div>
    {error && !editor && !target && <p className="admin-alert" role="alert">{error}</p>}
    <section className="catalog-panel"><div className="catalog-heading"><div><h2>Danh sách người dùng</h2><p>{rows.length} người dùng</p></div><button className="secondary-action" onClick={load}>Tải lại</button></div><div className="catalog-toolbar"><div className="catalog-search"><Icon name="search" size={18} /><input aria-label="Tìm người dùng" placeholder="Tìm tên, email, số điện thoại…" value={search} onChange={event => setSearch(event.target.value)} /></div></div>
      <div className="table-scroll" tabIndex={0} role="region" aria-label="Danh sách người dùng"><table className="catalog-table"><thead><tr><th>Họ tên</th><th>Email</th><th>Số điện thoại</th><th>Vai trò</th><th>Trạng thái</th><th className="actions-cell">Thao tác</th></tr></thead><tbody>{rows.map(row => <tr key={row.userid}><td><strong>{row.fullname}</strong>{Number(row.userid) === Number(currentUser?.id) && ' (bạn)'}</td><td>{row.email}</td><td>{row.phonenumber || '—'}</td><td>{row.rolename === 'admin' ? 'Admin' : row.rolename === 'customer' ? 'Khách hàng' : row.rolename || 'Chưa gán'}</td><td><span className={`status-badge ${row.isactive ? 'live' : 'paused'}`}>{row.isactive ? 'Hoạt động' : 'Đã khóa'}</span></td><td className="actions-cell"><button className="icon-button" aria-label={`Sửa ${row.fullname}`} onClick={() => { setError(''); setEditor({ row }) }}><Icon name="edit" size={16} /></button><button className="icon-button delete-button" aria-label={`Xóa ${row.fullname}`} disabled={Number(row.userid) === Number(currentUser?.id)} onClick={() => { setError(''); setTarget(row) }}><Icon name="trash" size={16} /></button></td></tr>)}</tbody></table>{!rows.length && <div className="table-empty">Không có người dùng phù hợp.</div>}</div>
    </section>
    {editor && <UserDialog row={editor.row} roles={data.roles} tiers={data.membership_tiers} busy={busy} error={error} onSave={save} onClose={() => { setError(''); setEditor(null) }} />}
    {target && <DeleteDialog user={target} busy={busy} error={error} onDelete={remove} onClose={() => { setError(''); setTarget(null) }} />}
  </>
}

function UserDialog({ row, roles, tiers, busy, error, onSave, onClose }) {
  const dialog = useRef(null)
  const [values, setValues] = useState({ fullname: row?.fullname || '', email: row?.email || '', phonenumber: row?.phonenumber || '', roleid: row?.roleid || roles.find(role => role.rolename === 'customer')?.roleid || '', membership_tier_id: row?.membership_tier_id || '', isactive: row ? Boolean(row.isactive) : true, password: '' })
  useEffect(() => { const node = dialog.current; node.showModal(); return () => node.close() }, [])
  function change(key, value) { setValues(previous => ({ ...previous, [key]: value })) }
  return <dialog ref={dialog} className="catalog-dialog" aria-labelledby="user-dialog-title" onCancel={event => { event.preventDefault(); if (!busy) onClose() }}><form onSubmit={event => { event.preventDefault(); onSave({ ...values, roleid: Number(values.roleid), membership_tier_id: values.membership_tier_id ? Number(values.membership_tier_id) : null, password: values.password || null }) }}><header className="dialog-header"><h2 id="user-dialog-title">{row ? 'Sửa người dùng' : 'Thêm người dùng'}</h2><button type="button" className="icon-button" aria-label="Đóng" onClick={onClose} disabled={busy}><Icon name="close" /></button></header><div className="dialog-fields">
    <div className="catalog-field"><label htmlFor="user-name">Họ tên *</label><input id="user-name" required maxLength={150} value={values.fullname} onChange={event => change('fullname', event.target.value)} /></div>
    <div className="catalog-field"><label htmlFor="user-email">Email *</label><input id="user-email" type="email" required maxLength={150} value={values.email} onChange={event => change('email', event.target.value)} /></div>
    <div className="catalog-field"><label htmlFor="user-phone">Số điện thoại</label><input id="user-phone" pattern="\+?[0-9]{9,15}" value={values.phonenumber} onChange={event => change('phonenumber', event.target.value)} /></div>
    <div className="catalog-field"><label htmlFor="user-role">Vai trò *</label><select id="user-role" required value={values.roleid} onChange={event => change('roleid', event.target.value)}><option value="">Chọn vai trò</option>{roles.map(role => <option key={role.roleid} value={role.roleid}>{role.rolename === 'admin' ? 'Admin' : 'Khách hàng'}</option>)}</select></div>
    {roles.find(role => Number(role.roleid) === Number(values.roleid))?.rolename === 'customer' && <div className="catalog-field"><label htmlFor="user-tier">Hạng hội viên</label><select id="user-tier" value={values.membership_tier_id} onChange={event => change('membership_tier_id', event.target.value)}><option value="">Mặc định Standard</option>{tiers.map(tier => <option key={tier.id} value={tier.id}>{tier.name}</option>)}</select></div>}
    <div className="catalog-field"><label htmlFor="user-password">{row ? 'Mật khẩu mới (để trống nếu không đổi)' : 'Mật khẩu *'}</label><input id="user-password" type="password" autoComplete="new-password" required={!row} minLength={8} maxLength={72} value={values.password} onChange={event => change('password', event.target.value)} /></div>
    <label><input type="checkbox" checked={values.isactive} onChange={event => change('isactive', event.target.checked)} /> Tài khoản hoạt động</label>
    {error && <p className="catalog-field-error" role="alert">{error}</p>}
  </div><footer className="dialog-footer"><button type="button" className="secondary-action" onClick={onClose} disabled={busy}>Hủy</button><button className="admin-primary" disabled={busy}>{busy ? 'Đang lưu…' : 'Lưu'}</button></footer></form></dialog>
}
function DeleteDialog({ user, busy, error, onClose, onDelete }) { const dialog = useRef(null); useEffect(() => { const node = dialog.current; node.showModal(); return () => node.close() }, []); return <dialog ref={dialog} className="catalog-dialog delete-dialog" aria-labelledby="delete-user-title" onCancel={event => { event.preventDefault(); if (!busy) onClose() }}><div className="delete-content"><h2 id="delete-user-title">Xóa người dùng?</h2><p>Xóa {user.fullname} ({user.email})? Thao tác này không thể hoàn tác.</p>{error && <p className="admin-alert" role="alert">{error}</p>}</div><footer className="dialog-footer"><button className="secondary-action" disabled={busy} onClick={onClose}>Hủy</button><button className="danger-action" disabled={busy} onClick={onDelete}>{busy ? 'Đang xóa…' : 'Xóa'}</button></footer></dialog> }
