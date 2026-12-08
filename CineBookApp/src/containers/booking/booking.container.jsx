import { useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import Icon from '../../components/Icon'
import BookingFlow from './components/booking-flow.component'
import './booking.css'

const steps = [
  { key: 'movie', label: 'Chọn phim' },
  { key: 'theater', label: 'Chọn rạp' },
  { key: 'showtime', label: 'Chọn suất' },
  { key: 'seats', label: 'Chọn ghế' },
  { key: 'fnb', label: 'Bỏng nước' },
  { key: 'review', label: 'Xác nhận' },
]

const demoMovies = [
  { id: 'movie-1', title: 'Mùa hè rực rỡ', meta: 'T13 · 112 phút', accent: 'summer' },
  { id: 'movie-2', title: 'Quỹ đạo bí ẩn', meta: 'T16 · 126 phút', accent: 'orbit' },
  { id: 'movie-3', title: 'Chuyến tàu lúc nửa đêm', meta: 'T13 · 104 phút', accent: 'midnight' },
]

const theaters = [
  { id: 'hn-1', city: 'Hà Nội', name: 'CineBook Vincom Bà Triệu', address: '191 Bà Triệu, Hai Bà Trưng' },
  { id: 'hn-2', city: 'Hà Nội', name: 'CineBook Times City', address: '458 Minh Khai, Hai Bà Trưng' },
  { id: 'hcm-1', city: 'TP. Hồ Chí Minh', name: 'CineBook Landmark 81', address: '208 Nguyễn Hữu Cảnh, Bình Thạnh' },
  { id: 'dn-1', city: 'Đà Nẵng', name: 'CineBook Vincom Ngô Quyền', address: '910A Ngô Quyền, Sơn Trà' },
]

const showtimes = ['09:40', '12:15', '15:00', '18:20', '21:10']
const fnbItems = [
  { id: 'combo-1', name: 'Combo Cinebook', detail: '1 bắp lớn + 2 nước', price: 129000 },
  { id: 'popcorn-1', name: 'Bắp caramel lớn', detail: 'Vị caramel', price: 59000 },
  { id: 'drink-1', name: 'Coca-Cola', detail: 'Ly 22 oz', price: 35000 },
]
const currency = amount => new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND', maximumFractionDigits: 0 }).format(amount)

export default function BookingContainer() {
  const { step = 'movie' } = useParams()
  const navigate = useNavigate()
  const currentIndex = Math.max(0, steps.findIndex(item => item.key === step))
  const [booking, setBooking] = useState({ movie: null, theater: null, date: 'Hôm nay, 22/11', showtime: null, seats: [], fnb: {} })
  const selectedMovie = demoMovies.find(item => item.id === booking.movie)
  const selectedTheater = theaters.find(item => item.id === booking.theater)
  const fnbTotal = useMemo(() => fnbItems.reduce((total, item) => total + item.price * (booking.fnb[item.id] || 0), 0), [booking.fnb])
  const seatTotal = booking.seats.length * 95000

  function setValue(key, value) { setBooking(current => ({ ...current, [key]: value })) }
  function goTo(index) {
    const allowed = steps.slice(0, currentIndex + 1).map(item => item.key)
    const target = steps[index]?.key
    if (target && allowed.includes(target)) navigate(`/dashboard/bookings/${target}`)
  }
  function next() { if (currentIndex < steps.length - 1) navigate(`/dashboard/bookings/${steps[currentIndex + 1].key}`) }
  function previous() { if (currentIndex > 0) navigate(`/dashboard/bookings/${steps[currentIndex - 1].key}`) }

  return <section className="booking-page">
    <header className="booking-heading">
      <div><span className="section-eyebrow">BOOK A MOVIE</span><h1>Đặt vé xem phim<span className="heading-dot">.</span></h1><p>Chọn trải nghiệm của bạn theo từng bước. Ghế chỉ được giữ khi bạn xác nhận đơn.</p></div>
      <span className="booking-preview"><Icon name="info" size={15} /> Bản UI demo · chưa giữ ghế</span>
    </header>
    <BookingFlow
      step={step}
      steps={steps}
      currentIndex={currentIndex}
      booking={booking}
      movies={demoMovies}
      theaters={theaters}
      showtimes={showtimes}
      fnbItems={fnbItems}
      selectedMovie={selectedMovie}
      selectedTheater={selectedTheater}
      fnbTotal={fnbTotal}
      seatTotal={seatTotal}
      currency={currency}
      onStep={goTo}
      onValue={setValue}
      onNext={next}
      onPrevious={previous}
    />
  </section>
}
