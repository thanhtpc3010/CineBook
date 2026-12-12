import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { useAuth } from '../../auth/auth.context'
import { bookingService } from '../../core/services/booking.service'
import { fetchMasterData } from '../../core/services/master-data.service'
import '../booking/booking.css'

export default function ShowtimesContainer() {
  const { user } = useAuth()
  const isAdmin = Boolean(user?.isAdmin)
  const [data, setData] = useState(null)
  const [showtimes, setShowtimes] = useState([])
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  useEffect(() => {
    let active = true
    Promise.all([isAdmin ? fetchMasterData({ force: true }) : Promise.resolve(null), bookingService.catalog()]).then(([master, catalog]) => {
      if (active) { setData(master); setShowtimes(catalog.showtimes) }
    }).catch(failure => { if (active) setError(failure.message) })
    return () => { active = false }
  }, [isAdmin])
  async function submit(event) {
    event.preventDefault()
    if (busy) return
    const form = event.currentTarget
    const values = Object.fromEntries(new FormData(form))
    setBusy(true); setError(''); setNotice('')
    try {
      const result = await bookingService.createShowtime({
        movieId: Number(values.movieId), screenId: Number(values.screenId),
        startsAt: values.startsAt + ':00+07:00', ticketPrice: values.ticketPrice,
      })
      setShowtimes(previous => [...previous, result].sort((a, b) => a.startsAt.localeCompare(b.startsAt)))
      setNotice('Đã tạo suất chiếu và mở bán ghế.')
      form.reset()
    } catch (failure) { setError(failure.message) } finally { setBusy(false) }
  }
  return <section className="booking-page"><header className="booking-heading"><div><h1>{isAdmin ? 'Quản lý suất chiếu' : 'Lịch chiếu đang mở bán'}</h1><p>{isAdmin ? 'Tạo lịch chiếu trên phòng đã cấu hình ghế. Hệ thống từ chối lịch trùng phòng.' : 'Chọn suất chiếu để xem sơ đồ ghế và đặt vé.'}</p></div></header>
    {error && <p className="booking-message" role="alert">{error}</p>}{notice && <p className="booking-message" role="status">{notice}</p>}
    {isAdmin && (!data ? <p>Đang tải danh mục phim và phòng…</p> : <form className="booking-stage showtime-form" onSubmit={submit}>
      <label>Phim<select name="movieId" required disabled={busy}><option value="">Chọn phim</option>{data.movies.filter(movie => Number(movie.status) !== 0).map(movie => <option key={movie.movieid} value={movie.movieid}>{movie.title}</option>)}</select></label>
      <label>Rạp / phòng chiếu<select name="screenId" required disabled={busy}><option value="">Chọn phòng</option>{data.screens.map(screen => <option key={screen.screenid} value={screen.screenid}>{data.theaters.find(theater => theater.theaterid === screen.theaterid)?.theatername} · {screen.screenname}</option>)}</select></label>
      <label>Ngày và giờ bắt đầu (giờ Việt Nam)<input name="startsAt" type="datetime-local" required disabled={busy} /></label>
      <label>Giá ghế tiêu chuẩn (VND)<input name="ticketPrice" type="number" min="1000" max="10000000" step="1000" required disabled={busy} /></label>
      <p>Giờ kết thúc được tính theo thời lượng phim. Giá ghế áp dụng thêm hệ số hạng ghế.</p>
      <button className="booking-next" disabled={busy}>{busy ? 'Đang tạo…' : 'Tạo suất chiếu'}</button>
    </form>)}
    <div className="showtime-list"><h2>Lịch chiếu mở bán</h2>{!showtimes.length && <p>Hiện chưa có suất chiếu mở bán.</p>}{showtimes.map(item => <article key={item.id}><strong>{item.movieTitle}</strong><p>{item.theaterName} · {item.screenName} · {new Date(item.startsAt).toLocaleString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh' })}</p><small>Giá gốc: {Number(item.ticketPrice).toLocaleString('vi-VN')} đ</small><p><Link to={'/dashboard/bookings/seats?showtimeId=' + item.id + '&movieId=' + item.movieId + '&theaterId=' + item.theaterId}>Chọn ghế cho suất này →</Link></p></article>)}</div>
  </section>
}
