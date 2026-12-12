import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { QRCodeSVG } from 'qrcode.react'
import { useAuth } from '../../auth/auth.context'
import { bookingService } from '../../core/services/booking.service'
import './booking.css'

export default function MyTicketsContainer() {
  const { user, checking } = useAuth()
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [attempt, setAttempt] = useState(0)
  const [paying, setPaying] = useState(null)
  useEffect(() => {
    setResult(null); setError('')
    if (!user) return
    const controller = new AbortController()
    bookingService.confirmed(controller.signal).then(tickets => { if (!controller.signal.aborted) setResult({ userId: user.id, tickets }) })
      .catch(failure => { if (!controller.signal.aborted) setError(failure.message) })
    return () => controller.abort()
  }, [user?.id, attempt])
  if (checking) return <section className="admin-empty">Đang kiểm tra tài khoản…</section>
  if (!user) return <section className="admin-empty"><h1>Vé đã đặt</h1><p>Đăng nhập để xem vé của bạn.</p><Link to="/login">Đăng nhập</Link></section>
  const tickets = result?.userId === user.id ? result.tickets : null
  async function confirmPayment(code) {
    setPaying(code); setError('')
    try { await bookingService.confirm(code); setAttempt(value => value + 1) } catch (failure) { setError(failure.message) } finally { setPaying(null) }
  }
  return <section className="booking-page"><header className="booking-heading"><div><h1>Vé đã đặt<span className="heading-dot">.</span></h1><p>Đơn của tài khoản {user.fullName || user.email} · {user.email}</p></div><Link to="/dashboard/bookings" className="admin-primary">Đặt vé mới</Link></header>
    {error && <div className="booking-message" role="alert">{error}<button onClick={() => setAttempt(value => value + 1)}>Thử lại</button></div>}
    {!tickets && !error && <p role="status">Đang tải vé…</p>}
    {tickets?.length === 0 && <div className="booking-stage"><p>Tài khoản này chưa có vé đã xác nhận hoặc đơn đang giữ ghế.</p></div>}
    <div className="my-ticket-list">{tickets?.map(ticket => <article className="booking-stage my-ticket" key={ticket.bookingCode}>
      <div>{ticket.bookingStatus === 'Held' && <span className="section-eyebrow">ĐANG GIỮ GHẾ</span>}<h2>{ticket.movieTitle}</h2><p>{ticket.theaterName} · {ticket.screenName}</p><p>{new Date(ticket.startsAt).toLocaleString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', dateStyle: 'full', timeStyle: 'short' })}</p><p>Ghế: <strong>{ticket.seats.join(', ')}</strong></p></div>
      <div><p>Mã đặt vé: <strong>{ticket.bookingCode}</strong></p><p>Tổng tiền: <strong>{Number(ticket.totalAmount).toLocaleString('vi-VN')} đ</strong></p><p>{ticket.paymentStatus === 'Paid' ? 'Đã thanh toán' : 'Chưa thanh toán'}</p>{ticket.bookingStatus === 'Held' ? <><p>Giữ đến {new Date(ticket.expiresAt).toLocaleString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh' })}. Chưa phải vé đã xác nhận.</p><Link to="/dashboard/bookings/seats">Tiếp tục đặt vé</Link></> : ticket.paymentStatus === 'Pending' && <><p>Thanh toán giả lập, không thu tiền thực tế.</p><button className="secondary-action" disabled={Boolean(paying)} onClick={() => confirmPayment(ticket.bookingCode)}>{paying === ticket.bookingCode ? 'Đang xác nhận…' : 'Xác nhận thanh toán'}</button></>}</div>
      {ticket.bookingStatus === 'Confirmed' && ticket.paymentStatus === 'Paid' && <div className="ticket-qr"><QRCodeSVG value={ticket.bookingCode} size={144} marginSize={4} title={`Mã QR vé ${ticket.bookingCode}`} /><small>Mã QR vé</small></div>}
    </article>)}</div>
  </section>
}
