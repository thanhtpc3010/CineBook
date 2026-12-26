import { Link } from 'react-router-dom'
import { useMemo, useState } from 'react'
import Icon from '../../../components/Icon'
import FnbImage from '../../../components/FnbImage'

const dateFormatter = new Intl.DateTimeFormat('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', weekday: 'short', day: '2-digit', month: '2-digit' })
const timeFormatter = new Intl.DateTimeFormat('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', hour: '2-digit', minute: '2-digit' })
const dayFormatter = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Ho_Chi_Minh', year: 'numeric', month: '2-digit', day: '2-digit' })
const dateLabel = value => dateFormatter.format(new Date(value))
const timeLabel = value => timeFormatter.format(new Date(value))
const dayKey = value => dayFormatter.format(new Date(value))

export default function BookingFlow(props) {
  const { steps, currentIndex, onStep, locked } = props
  return <div className="booking-flow">
    <ol className="booking-progress" aria-label="Tiến trình đặt vé">{steps.map((item, index) => <li key={item.key} className={index === currentIndex ? 'active' : index < currentIndex ? 'complete' : ''}>
      <button type="button" disabled={locked || index > currentIndex} onClick={() => onStep(index)} aria-current={index === currentIndex ? 'step' : undefined}><span>{index < currentIndex ? <Icon name="check" size={14} /> : index + 1}</span>{item.label}</button>
    </li>)}</ol>
    <div className="booking-workspace"><main className="booking-stage" aria-busy={props.saving}><p className="booking-saving" role="status">{props.saving ? 'Đang xác nhận lựa chọn với rạp…' : ''}</p>{renderStage(props)}</main><BookingSummary {...props} /></div>
  </div>
}
function renderStage(props) {
  switch (props.step) {
    case 'theater': return <TheaterStep {...props} />
    case 'showtime': return <ShowtimeStep {...props} />
    case 'seats': return <SeatsStep {...props} />
    case 'fnb': return <FnbStep {...props} />
    case 'review': return <ReviewStep {...props} />
    default: return <MovieStep {...props} />
  }
}
function StageHeader({ number, title, children }) {
  return <header className="booking-stage-heading"><span>BƯỚC {number} / 6</span><h2>{title}</h2><p>{children}</p></header>
}
function Footer({ currentIndex, canProceed, onPrevious, onConfirm, locked, final = false }) {
  return <footer className="booking-actions"><button className="booking-back" type="button" onClick={onPrevious} disabled={locked || !currentIndex}>Quay lại</button>{final && <button className="booking-next" type="button" onClick={onConfirm} disabled={locked || !canProceed}>Xác nhận thanh toán <Icon name="arrow" size={16} /></button>}</footer>
}
function MovieStep(props) {
  const { movies, choice, onChoice, locked } = props
  return <><StageHeader number={1} title="Bạn muốn xem phim gì?">Chọn phim để tìm rạp và suất chiếu đang mở bán.</StageHeader>
    <div className="booking-choice-grid">{movies.map(movie => <button disabled={locked} type="button" onClick={() => onChoice('movieId', movie.id)} className={'booking-movie-choice ' + (choice.movieId === movie.id ? 'selected' : '')} key={movie.id}><span className="movie-choice-art">{movie.posterUrl && <img src={movie.posterUrl} alt="" loading="lazy" />}CINEBOOK</span><strong>{movie.title}</strong><small>{movie.duration} phút</small><i><Icon name="check" size={14} /></i></button>)}</div>
    {!movies.length && <p>Chưa có phim mở bán.</p>}<Footer {...props} canProceed={Boolean(choice.movieId)} /></>
}
function TheaterStep(props) {
  const { theaters, showtimes, choice, onChoice, locked } = props
  const available = theaters.filter(theater => showtimes.some(item => item.theaterId === theater.id && item.movieId === choice.movieId))
  return <><StageHeader number={2} title="Chọn rạp thuận tiện">Chỉ hiển thị rạp có suất chiếu cho phim bạn đã chọn.</StageHeader>
    <div className="theater-choices">{available.map(theater => <button disabled={locked} type="button" className={choice.theaterId === theater.id ? 'selected' : ''} onClick={() => onChoice('theaterId', theater.id)} key={theater.id}><Icon name="pin" size={18} /><span><strong>{theater.name}</strong><small>{theater.city} · {theater.address}</small></span><i><Icon name="check" size={14} /></i></button>)}</div>
    {!available.length && <p>Phim này chưa có lịch chiếu mở bán. Bạn có thể chọn phim khác.</p>}<Footer {...props} canProceed={available.some(item => item.id === choice.theaterId)} /></>
}
function ShowtimeStep(props) {
  const { showtimes, choice, onChoice, locked, currency } = props
  const [selectedDay, setSelectedDay] = useState('')
  const { available, dates } = useMemo(() => {
    const available = showtimes.filter(item => item.movieId === choice.movieId && item.theaterId === choice.theaterId).sort((a, b) => a.startsAt.localeCompare(b.startsAt))
    const dates = [...new Map(available.map(item => [dayKey(item.startsAt), item.startsAt])).entries()]
    return { available, dates }
  }, [showtimes, choice.movieId, choice.theaterId])
  const chosenStart = showtimes.find(item => item.id === choice.showtimeId)?.startsAt || dates[0]?.[1]
  const chosenDay = chosenStart ? dayKey(chosenStart) : ''
  const activeDay = dates.some(([key]) => key === selectedDay) ? selectedDay : chosenDay
  const visible = available.filter(item => dayKey(item.startsAt) === activeDay)
  return <><StageHeader number={3} title="Chọn ngày và suất chiếu">Mỗi suất có sơ đồ giữ ghế riêng. Giờ chiếu hiển thị theo giờ Việt Nam.</StageHeader>
    <div className="date-strip booking-dates" role="group" aria-label="Chọn ngày chiếu">{dates.map(([key, value]) => <button type="button" key={key} className={key === activeDay ? 'selected' : ''} aria-pressed={key === activeDay} disabled={locked} onClick={() => setSelectedDay(key)}>{dateLabel(value)}</button>)}</div>
    {available.length > 0 && <p className="showtime-count">{visible.length} suất chiếu trong ngày</p>}
    <div className="showtime-grid">{visible.map(item => <button disabled={locked} key={item.id} type="button" className={choice.showtimeId === item.id ? 'selected' : ''} onClick={() => onChoice('showtimeId', item.id)}><small>{dateLabel(item.startsAt)}</small><strong>{timeLabel(item.startsAt)}</strong><small>{item.screenName} · {item.experience}</small><small>{item.ticketPrice !== null ? `Từ ${currency(item.ticketPrice)}` : 'Chưa có giá ghế'}</small></button>)}</div>
    {!available.length && <p>Chưa có suất chiếu phù hợp.</p>}<Footer {...props} canProceed={available.some(item => item.id === choice.showtimeId)} /></>
}
function SeatsStep(props) {
  const { seats, hold, onSeat, locked, user, choice, currency, pendingSeatIds } = props
  const selected = hold?.seats.map(item => item.id) || []
  const rows = seats ? [...new Set(seats.map(item => item.row))] : []
  const returnTo = '/dashboard/bookings/seats?movieId=' + choice.movieId + '&theaterId=' + choice.theaterId + '&showtimeId=' + choice.showtimeId
  return <><StageHeader number={4} title="Chọn ghế của bạn">Chọn ghế để giữ chỗ và chuyển sang chọn bỏng nước. Bạn có thể quay lại để chọn thêm ghế.</StageHeader>
    {!user && <p className="booking-message"><Link to={'/login?returnTo=' + encodeURIComponent(returnTo)}>Đăng nhập để chọn và giữ ghế</Link></p>}
    <div className="screen">MÀN HÌNH</div><div className="seat-map live-seat-map" aria-label="Sơ đồ ghế theo suất chiếu">
      {!seats && <p role="status">Đang tải sơ đồ ghế…</p>}{seats?.length === 0 && <p>Phòng chưa có ghế mở bán.</p>}
      {rows.map(row => {
        const rowSeats = seats.filter(item => item.row === row)
        return <div className="seat-row" key={row}><strong>{row}</strong>{rowSeats.map(seat => {
          const category = seat.category?.trim().toLocaleLowerCase('vi')
          const isDouble = category === 'ghế đôi'
          const partnerNumber = seat.number % 2 ? seat.number + 1 : seat.number - 1
          const partner = isDouble && rowSeats.find(item => item.number === partnerNumber && item.category?.trim().toLocaleLowerCase('vi') === 'ghế đôi')
          if (isDouble && partner && seat.number % 2 === 0) return null
          const group = partner ? [seat, partner] : [seat]
          const own = group.every(item => selected.includes(item.id))
          const updating = pendingSeatIds && group.some(item => pendingSeatIds.includes(item.id) !== selected.includes(item.id))
          const unavailable = (isDouble && !partner) || group.some(item => item.status !== 'Available' && !selected.includes(item.id))
          const isHeld = group.some(item => item.status === 'Held' && !selected.includes(item.id))
          const price = isDouble ? seat.price : (hold?.seats.find(item => item.id === seat.id)?.price ?? seat.price)
          const label = group.map(item => item.label).join(' – ')
          const status = updating ? 'đang xác nhận lựa chọn' : own ? 'bạn đang giữ' : unavailable ? (isHeld ? 'đang được giữ' : 'không còn trống') : 'còn trống'
          return <button type="button" key={seat.id} className={'seat ' + (isDouble ? 'seat-double ' : category === 'vip' ? 'seat-vip ' : '') + (own ? 'selected ' : '') + (updating ? 'pending ' : '') + (unavailable ? isHeld ? 'held' : 'unavailable' : '')} disabled={locked || !user || unavailable} onClick={() => onSeat(seat.id)} aria-pressed={own} aria-label={label + ', ' + seat.category + ', ' + currency(price) + ', ' + status} title={seat.category + ' · ' + currency(price)}>{label}</button>
        })}</div>
      })}</div>
    <div className="seat-legend"><span><i className="available" />Standard</span><span><i className="vip" />VIP</span><span><i className="double" />Ghế đôi</span><span><i className="chosen" />Bạn giữ</span><span><i className="held" />Đang giữ</span><span><i className="taken" />Đã bán</span><span>Giá ghế đôi tính cho cả cặp.</span></div>
    <Footer {...props} canProceed={selected.length > 0} /></>
}
function FnbStep(props) {
  const { fnbItems, hold, onFnb, locked, currency, menuError, pendingFnbItems } = props
  return <><StageHeader number={5} title="Thêm bỏng nước?">Bạn có thể bỏ qua bước này. Thời gian giữ ghế vẫn tiếp tục đếm.</StageHeader>
    {menuError && <p role="alert">{menuError}</p>}<div className="fnb-list">{fnbItems.map(item => {
      const selected = hold?.fnbItems.find(row => row.type === item.type && row.itemId === item.id)
      const quantity = pendingFnbItems ? pendingFnbItems.find(row => row.type === item.type && row.itemId === item.id)?.quantity || 0 : selected?.quantity || 0
      return <article key={item.type + item.id}><FnbImage product={item} /><div className="fnb-choice-copy"><strong>{item.name}</strong><b>{currency(selected?.unitPrice ?? item.price)}</b></div><div className="quantity-control"><button aria-label={'Bớt ' + item.name} type="button" onClick={() => onFnb(item, quantity - 1)} disabled={locked || !quantity}>−</button><output>{quantity}</output><button aria-label={'Thêm ' + item.name} type="button" onClick={() => onFnb(item, quantity + 1)} disabled={locked || quantity >= 20}>+</button></div></article>
    })}</div>{fnbItems.length > 0 && <p className="fnb-image-note">Hình ảnh mang tính minh họa.</p>}{!fnbItems.length && !menuError && <p>Chưa có thực đơn bỏng nước.</p>}<div className="booking-fnb-choice"><button type="button" className="secondary-action" disabled={locked || !hold} onClick={props.onNext}>{hold?.fnbItems.length ? 'Hoàn tất chọn món' : 'Không chọn bỏng nước'}</button></div><Footer {...props} /></>
}
function ReviewStep(props) {
  const { hold, selectedMovie, selectedTheater, selectedShowtime, countdown } = props
  return <><StageHeader number={6} title="Kiểm tra đơn giữ chỗ">Các ghế của bạn đang được giữ riêng cho suất chiếu đã chọn.</StageHeader>
    <div className="review-notice"><Icon name="info" size={18} /><span><strong>Còn {countdown} để hoàn tất.</strong> Xác nhận sẽ khóa ghế và đánh dấu đã thanh toán. Đây là thanh toán giả lập, không thu tiền thực tế.</span></div>
    <dl className="review-details"><div><dt>Mã giữ chỗ</dt><dd>{hold?.bookingCode}</dd></div><div><dt>Phim</dt><dd>{selectedMovie?.title}</dd></div><div><dt>Rạp / phòng</dt><dd>{selectedTheater?.name} · {selectedShowtime?.screenName}</dd></div><div><dt>Suất chiếu</dt><dd>{selectedShowtime && dateLabel(selectedShowtime.startsAt) + ' · ' + timeLabel(selectedShowtime.startsAt)}</dd></div></dl>
    <Footer {...props} canProceed={Boolean(hold)} final /></>
}
function BookingSummary({ hold, selectedMovie, selectedTheater, selectedShowtime, currency }) {
  return <aside className="booking-summary"><span>ĐƠN HÀNG CỦA BẠN</span><h3>{selectedMovie?.title || 'Chưa chọn phim'}</h3><dl><div><dt>Rạp / phòng</dt><dd>{selectedTheater?.name || '—'} {selectedShowtime ? '· ' + selectedShowtime.screenName : ''}</dd></div><div><dt>Suất chiếu</dt><dd>{selectedShowtime ? dateLabel(selectedShowtime.startsAt) + ' · ' + timeLabel(selectedShowtime.startsAt) : '—'}</dd></div><div><dt>Ghế đang giữ</dt><dd>{hold?.seats.map(item => item.label).join(', ') || 'Chưa giữ ghế'}</dd></div>{hold?.fnbItems.length > 0 && <div><dt>Bỏng nước</dt><dd>{hold.fnbItems.reduce((sum, item) => sum + item.quantity, 0)} phần</dd></div>}</dl><div className="summary-price"><span>Tổng tiền</span><strong>{hold ? currency(hold.totalAmount) : '—'}</strong></div><small>{hold ? 'Giá đã được xác nhận khi giữ chỗ. Đơn chưa thanh toán.' : 'Chọn ghế để rạp xác nhận giá và giữ chỗ.'}</small></aside>
}
