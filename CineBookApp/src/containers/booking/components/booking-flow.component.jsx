import { Link } from 'react-router-dom'
import Icon from '../../../components/Icon'

const dateLabel = value => new Date(value).toLocaleDateString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', weekday: 'short', day: '2-digit', month: '2-digit' })
const timeLabel = value => new Date(value).toLocaleTimeString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', hour: '2-digit', minute: '2-digit' })

export default function BookingFlow(props) {
  const { steps, currentIndex, onStep, locked } = props
  return <div className="booking-flow">
    <ol className="booking-progress" aria-label="Tiến trình đặt vé">{steps.map((item, index) => <li key={item.key} className={index === currentIndex ? 'active' : index < currentIndex ? 'complete' : ''}>
      <button type="button" disabled={locked || index > currentIndex} onClick={() => onStep(index)} aria-current={index === currentIndex ? 'step' : undefined}><span>{index < currentIndex ? <Icon name="check" size={14} /> : index + 1}</span>{item.label}</button>
    </li>)}</ol>
    <div className="booking-workspace"><main className="booking-stage">{renderStage(props)}</main><BookingSummary {...props} /></div>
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
function Footer({ currentIndex, canProceed, onNext, onPrevious, locked, final = false }) {
  return <footer className="booking-actions"><button className="booking-back" type="button" onClick={onPrevious} disabled={locked || !currentIndex}>Quay lại</button><button className="booking-next" type="button" onClick={onNext} disabled={locked || !canProceed || final}>{final ? 'Thanh toán chưa mở' : 'Tiếp tục'} <Icon name="arrow" size={16} /></button></footer>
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
  const available = showtimes.filter(item => item.movieId === choice.movieId && item.theaterId === choice.theaterId)
  return <><StageHeader number={3} title="Chọn ngày và suất chiếu">Mỗi suất có sơ đồ giữ ghế riêng. Giờ chiếu hiển thị theo giờ Việt Nam.</StageHeader><div className="showtime-grid">{available.map(item => <button disabled={locked} key={item.id} type="button" className={choice.showtimeId === item.id ? 'selected' : ''} onClick={() => onChoice('showtimeId', item.id)}><small>{dateLabel(item.startsAt)}</small><strong>{timeLabel(item.startsAt)}</strong><small>{item.screenName} · {item.experience}</small><small>Từ {currency(item.ticketPrice)}</small></button>)}</div>
    {!available.length && <p>Chưa có suất chiếu phù hợp.</p>}<Footer {...props} canProceed={available.some(item => item.id === choice.showtimeId)} /></>
}
function SeatsStep(props) {
  const { seats, hold, onSeat, locked, user, choice, currency } = props
  const selected = hold?.seats.map(item => item.id) || []
  const rows = seats ? [...new Set(seats.map(item => item.row))] : []
  const returnTo = '/dashboard/bookings/seats?movieId=' + choice.movieId + '&theaterId=' + choice.theaterId + '&showtimeId=' + choice.showtimeId
  return <><StageHeader number={4} title="Chọn ghế của bạn">Ghế được giữ ngay khi rạp xác nhận, tối đa 10 phút từ lần chọn đầu tiên.</StageHeader>
    {!user && <p className="booking-message"><Link to={'/login?returnTo=' + encodeURIComponent(returnTo)}>Đăng nhập để chọn và giữ ghế</Link></p>}
    <div className="screen">MÀN HÌNH</div><div className="seat-map live-seat-map" aria-label="Sơ đồ ghế theo suất chiếu">
      {!seats && <p role="status">Đang tải sơ đồ ghế…</p>}{seats?.length === 0 && <p>Phòng chưa có ghế mở bán.</p>}
      {rows.map(row => <div className="seat-row" key={row}><strong>{row}</strong>{seats.filter(item => item.row === row).map(seat => {
        const own = selected.includes(seat.id)
        const unavailable = seat.status !== 'Available' && !own
        const price = hold?.seats.find(item => item.id === seat.id)?.price ?? seat.price
        return <button type="button" key={seat.id} className={'seat ' + (own ? 'selected ' : '') + (unavailable ? seat.status === 'Held' ? 'held' : 'unavailable' : '')} disabled={locked || !user || unavailable} onClick={() => onSeat(seat.id)} aria-pressed={own} aria-label={seat.label + ', ' + seat.category + ', ' + currency(price) + ', ' + (own ? 'bạn đang giữ' : seat.status === 'Held' ? 'đang được giữ' : seat.status === 'Sold' ? 'đã bán' : 'còn trống')} title={seat.category + ' · ' + currency(price)}>{seat.label}</button>
      })}</div>)}</div>
    <div className="seat-legend"><span><i className="available" />Trống</span><span><i className="chosen" />Bạn giữ</span><span><i className="held" />Đang giữ</span><span><i className="taken" />Đã bán</span></div>
    <Footer {...props} canProceed={selected.length > 0} /></>
}
function FnbStep(props) {
  const { fnbItems, hold, onFnb, locked, currency, menuError } = props
  return <><StageHeader number={5} title="Thêm bỏng nước?">Bạn có thể bỏ qua bước này. Thời gian giữ ghế vẫn tiếp tục đếm.</StageHeader>
    {menuError && <p role="alert">{menuError}</p>}<div className="fnb-list">{fnbItems.map(item => {
      const selected = hold?.fnbItems.find(row => row.type === item.type && row.itemId === item.id)
      const quantity = selected?.quantity || 0
      return <article key={item.type + item.id}><div><strong>{item.name}</strong><b>{currency(selected?.unitPrice ?? item.price)}</b></div><div className="quantity-control"><button aria-label={'Bớt ' + item.name} type="button" onClick={() => onFnb(item, quantity - 1)} disabled={locked || !quantity}>−</button><output>{quantity}</output><button aria-label={'Thêm ' + item.name} type="button" onClick={() => onFnb(item, quantity + 1)} disabled={locked || quantity >= 20}>+</button></div></article>
    })}</div>{!fnbItems.length && !menuError && <p>Chưa có thực đơn bỏng nước.</p>}<Footer {...props} canProceed={Boolean(hold)} /></>
}
function ReviewStep(props) {
  const { hold, selectedMovie, selectedTheater, selectedShowtime, countdown } = props
  return <><StageHeader number={6} title="Kiểm tra đơn giữ chỗ">Các ghế của bạn đang được giữ riêng cho suất chiếu đã chọn.</StageHeader>
    <div className="review-notice"><Icon name="info" size={18} /><span><strong>Còn {countdown} để hoàn tất.</strong> Thanh toán trực tuyến hiện chưa mở. Đơn chưa phải vé hợp lệ; ghế sẽ tự nhả khi hết thời gian.</span></div>
    <dl className="review-details"><div><dt>Mã giữ chỗ</dt><dd>{hold?.bookingCode}</dd></div><div><dt>Phim</dt><dd>{selectedMovie?.title}</dd></div><div><dt>Rạp / phòng</dt><dd>{selectedTheater?.name} · {selectedShowtime?.screenName}</dd></div><div><dt>Suất chiếu</dt><dd>{selectedShowtime && dateLabel(selectedShowtime.startsAt) + ' · ' + timeLabel(selectedShowtime.startsAt)}</dd></div></dl><Footer {...props} final /></>
}
function BookingSummary({ hold, selectedMovie, selectedTheater, selectedShowtime, currency }) {
  return <aside className="booking-summary"><span>ĐƠN HÀNG CỦA BẠN</span><h3>{selectedMovie?.title || 'Chưa chọn phim'}</h3><dl><div><dt>Rạp / phòng</dt><dd>{selectedTheater?.name || '—'} {selectedShowtime ? '· ' + selectedShowtime.screenName : ''}</dd></div><div><dt>Suất chiếu</dt><dd>{selectedShowtime ? dateLabel(selectedShowtime.startsAt) + ' · ' + timeLabel(selectedShowtime.startsAt) : '—'}</dd></div><div><dt>Ghế đang giữ</dt><dd>{hold?.seats.map(item => item.label).join(', ') || 'Chưa giữ ghế'}</dd></div>{hold?.fnbItems.length > 0 && <div><dt>Bỏng nước</dt><dd>{hold.fnbItems.reduce((sum, item) => sum + item.quantity, 0)} phần</dd></div>}</dl><div className="summary-price"><span>Tổng tiền</span><strong>{hold ? currency(hold.totalAmount) : '—'}</strong></div><small>{hold ? 'Giá đã được xác nhận khi giữ chỗ. Đơn chưa thanh toán.' : 'Chọn ghế để rạp xác nhận giá và giữ chỗ.'}</small></aside>
}
