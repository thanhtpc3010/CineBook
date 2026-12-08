import Icon from '../../../components/Icon'

export default function BookingFlow(props) {
  const { steps, currentIndex, onStep } = props
  return <div className="booking-flow">
    <ol className="booking-progress" aria-label="Tiến trình đặt vé">
      {steps.map((item, index) => <li key={item.key} className={index === currentIndex ? 'active' : index < currentIndex ? 'complete' : ''}>
        <button type="button" disabled={index > currentIndex} onClick={() => onStep(index)} aria-current={index === currentIndex ? 'step' : undefined}><span>{index < currentIndex ? <Icon name="check" size={14} /> : index + 1}</span>{item.label}</button>
      </li>)}
    </ol>
    <div className="booking-workspace">
      <main className="booking-stage">{renderStage(props)}</main>
      <BookingSummary {...props} />
    </div>
  </div>
}

function renderStage(props) {
  switch (props.step) {
    case 'movie': return <MovieStep {...props} />
    case 'theater': return <TheaterStep {...props} />
    case 'showtime': return <ShowtimeStep {...props} />
    case 'seats': return <SeatsStep {...props} />
    case 'fnb': return <FnbStep {...props} />
    case 'review': return <ReviewStep {...props} />
    default: return <MovieStep {...props} />
  }
}

function StageHeader({ eyebrow, title, description }) { return <header className="booking-stage-heading"><span>{eyebrow}</span><h2>{title}</h2><p>{description}</p></header> }
function Footer({ currentIndex, canProceed, onNext, onPrevious, final = false }) { return <footer className="booking-actions"><button className="booking-back" type="button" onClick={onPrevious} disabled={!currentIndex}>Quay lại</button><button className="booking-next" type="button" onClick={onNext} disabled={!canProceed}>{final ? 'Tiếp tục thanh toán' : 'Tiếp tục'} <Icon name="arrow" size={16} /></button></footer> }

function MovieStep({ movies, booking, onValue, currentIndex, onNext, onPrevious }) {
  return <><StageHeader eyebrow="BƯỚC 1 / 6" title="Bạn muốn xem phim gì?" description="Chọn một bộ phim để xem rạp và suất chiếu đang có." /><div className="booking-choice-grid movie-choices">{movies.map(movie => <button type="button" onClick={() => onValue('movie', movie.id)} className={`booking-movie-choice ${booking.movie === movie.id ? 'selected' : ''}`} key={movie.id}><span className={`movie-choice-art ${movie.accent}`}>CINEBOOK</span><strong>{movie.title}</strong><small>{movie.meta}</small><i><Icon name="check" size={14} /></i></button>)}</div><Footer currentIndex={currentIndex} canProceed={Boolean(booking.movie)} onNext={onNext} onPrevious={onPrevious} /></>
}

function TheaterStep({ theaters, booking, onValue, currentIndex, onNext, onPrevious }) {
  const cities = [...new Set(theaters.map(item => item.city))]
  const [firstCity] = cities
  const selectedCity = theaters.find(item => item.id === booking.theater)?.city || firstCity
  return <><StageHeader eyebrow="BƯỚC 2 / 6" title="Chọn rạp thuận tiện" description="Bạn có thể đổi thành phố trước khi chọn rạp." /><div className="city-pills">{cities.map(city => <button type="button" className={selectedCity === city ? 'selected' : ''} onClick={() => { const theater = theaters.find(item => item.city === city); onValue('theater', theater.id) }} key={city}>{city}</button>)}</div><div className="theater-choices">{theaters.filter(item => item.city === selectedCity).map(theater => <button type="button" className={booking.theater === theater.id ? 'selected' : ''} onClick={() => onValue('theater', theater.id)} key={theater.id}><Icon name="pin" size={18} /><span><strong>{theater.name}</strong><small>{theater.address}</small></span><i><Icon name="check" size={14} /></i></button>)}</div><Footer currentIndex={currentIndex} canProceed={Boolean(booking.theater)} onNext={onNext} onPrevious={onPrevious} /></>
}

function ShowtimeStep({ booking, onValue, showtimes, currentIndex, onNext, onPrevious }) {
  return <><StageHeader eyebrow="BƯỚC 3 / 6" title="Chọn ngày và suất chiếu" description="Các suất dưới đây là dữ liệu giao diện mẫu; dữ liệu thật sẽ đến từ API showtime." /><div className="date-strip">{['Hôm nay, 22/11', 'CN, 23/11', 'T2, 24/11', 'T3, 25/11'].map(date => <button key={date} type="button" className={booking.date === date ? 'selected' : ''} onClick={() => onValue('date', date)}>{date}</button>)}</div><div className="showtime-grid">{showtimes.map(time => <button key={time} type="button" className={booking.showtime === time ? 'selected' : ''} onClick={() => onValue('showtime', time)}><strong>{time}</strong><small>2D Phụ đề</small></button>)}</div><Footer currentIndex={currentIndex} canProceed={Boolean(booking.showtime)} onNext={onNext} onPrevious={onPrevious} /></>
}

function SeatsStep({ booking, onValue, currentIndex, onNext, onPrevious }) {
  const seats = ['A1', 'A2', 'A3', 'A4', 'A5', 'B1', 'B2', 'B3', 'B4', 'B5', 'C1', 'C2', 'C3', 'C4', 'C5', 'D1', 'D2', 'D3', 'D4', 'D5']
  function toggleSeat(seat) { onValue('seats', booking.seats.includes(seat) ? booking.seats.filter(item => item !== seat) : [...booking.seats, seat]) }
  return <><StageHeader eyebrow="BƯỚC 4 / 6" title="Chọn ghế của bạn" description="Ghế đang chọn chỉ là tạm thời. Hệ thống sẽ kiểm tra lại khi xác nhận đơn." /><div className="screen">MÀN HÌNH</div><div className="seat-map" aria-label="Sơ đồ ghế">{seats.map((seat, index) => <button type="button" key={seat} className={`seat ${booking.seats.includes(seat) ? 'selected' : ''} ${index === 7 || index === 16 ? 'unavailable' : ''}`} disabled={index === 7 || index === 16} onClick={() => toggleSeat(seat)} aria-pressed={booking.seats.includes(seat)}>{seat}</button>)}</div><div className="seat-legend"><span><i className="available" />Trống</span><span><i className="chosen" />Đang chọn</span><span><i className="taken" />Đã bán</span></div><Footer currentIndex={currentIndex} canProceed={booking.seats.length > 0} onNext={onNext} onPrevious={onPrevious} /></>
}

function FnbStep({ fnbItems, booking, onValue, currentIndex, onNext, onPrevious, currency }) {
  function change(item, amount) { onValue('fnb', { ...booking.fnb, [item.id]: Math.max(0, (booking.fnb[item.id] || 0) + amount) }) }
  return <><StageHeader eyebrow="BƯỚC 5 / 6" title="Thêm bỏng nước?" description="Không bắt buộc. Bạn vẫn có thể tiếp tục nếu không chọn sản phẩm nào." /><div className="fnb-list">{fnbItems.map(item => <article key={item.id}><div><strong>{item.name}</strong><small>{item.detail}</small><b>{currency(item.price)}</b></div><div className="quantity-control"><button type="button" onClick={() => change(item, -1)} disabled={!booking.fnb[item.id]}>−</button><output>{booking.fnb[item.id] || 0}</output><button type="button" onClick={() => change(item, 1)}>+</button></div></article>)}</div><Footer currentIndex={currentIndex} canProceed onNext={onNext} onPrevious={onPrevious} /></>
}

function ReviewStep({ currentIndex, onNext, onPrevious, selectedMovie, selectedTheater }) {
  return <><StageHeader eyebrow="BƯỚC 6 / 6" title="Kiểm tra đơn đặt vé" description="Bước tiếp theo sẽ yêu cầu đăng nhập và giữ ghế trong 10 phút trước khi thanh toán." /><div className="review-notice"><Icon name="info" size={18} /><span><strong>Ghế chưa được giữ.</strong> Khi backend booking hoàn thiện, thao tác tiếp theo sẽ tạo booking trạng thái HELD và bắt đầu đếm ngược.</span></div><dl className="review-details"><div><dt>Phim</dt><dd>{selectedMovie?.title}</dd></div><div><dt>Rạp</dt><dd>{selectedTheater?.name}</dd></div></dl><Footer currentIndex={currentIndex} canProceed onNext={onNext} onPrevious={onPrevious} final /></>
}

function BookingSummary({ booking, selectedMovie, selectedTheater, seatTotal, fnbTotal, currency }) {
  const total = seatTotal + fnbTotal
  return <aside className="booking-summary"><span>ĐƠN HÀNG CỦA BẠN</span><h3>{selectedMovie?.title || 'Chưa chọn phim'}</h3><dl><div><dt>Rạp</dt><dd>{selectedTheater?.name || '—'}</dd></div><div><dt>Suất chiếu</dt><dd>{booking.showtime ? `${booking.date} · ${booking.showtime}` : '—'}</dd></div><div><dt>Ghế</dt><dd>{booking.seats.length ? booking.seats.join(', ') : '—'}</dd></div></dl><div className="summary-price"><span>Tạm tính</span><strong>{currency(total)}</strong></div><small>Giá và tình trạng ghế sẽ được xác nhận bởi hệ thống ở bước thanh toán.</small></aside>
}
