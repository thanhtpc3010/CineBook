import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { useAuth } from '../../auth/auth.context'
import { bookingService } from '../../core/services/booking.service'
import { fetchFnbMenu } from '../../core/services/fnb.service'
import { ensureCsrfToken } from '../../core/services/auth.service'
import { formatCountdown, remainingSeconds } from '../../core/services/booking-clock'
import BookingFlow from './components/booking-flow.component'
import './booking.css'

const steps = [
  { key: 'movie', label: 'Chọn phim' }, { key: 'theater', label: 'Chọn rạp' },
  { key: 'showtime', label: 'Chọn suất' }, { key: 'seats', label: 'Chọn ghế' },
  { key: 'fnb', label: 'Bỏng nước' }, { key: 'review', label: 'Xác nhận' },
]
const moneyFormatter = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND', maximumFractionDigits: 0 })
const currency = amount => moneyFormatter.format(Number(amount))
const emptyChoice = { movieId: null, theaterId: null, showtimeId: null }

export default function BookingContainer() {
  const { step = 'movie' } = useParams()
  const [search] = useSearchParams()
  const initialMovieId = Number(search.get('movieId')) || null
  const { user, checking } = useAuth()
  const navigate = useNavigate()
  const [catalog, setCatalog] = useState(null)
  const [menu, setMenu] = useState({ items: [], combos: [] })
  const [menuError, setMenuError] = useState('')
  const [choice, setChoice] = useState({ movieId: initialMovieId, theaterId: Number(search.get('theaterId')) || null, showtimeId: Number(search.get('showtimeId')) || null })
  const [hold, setHold] = useState(null)
  const [seats, setSeats] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [pending, setPending] = useState(null)
  const [reload, setReload] = useState(0)
  const [refresh, setRefresh] = useState(0)
  const [clock, setClock] = useState(() => performance.now())
  const busyRef = useRef(false)
  const pendingRef = useRef(false)
  const mutationVersion = useRef(0)
  const holdRef = useRef(null)
  const userId = user?.id
  const hasHold = Boolean(hold)

  function acceptHold(data) {
    holdRef.current = data?.bookingStatus === 'Held' ? data : null
    setHold(data?.bookingStatus === 'Held' ? { ...data, receivedAt: performance.now() } : null)
  }

  useEffect(() => {
    if (checking) return
    const controller = new AbortController()
    Promise.all([bookingService.catalog(controller.signal), userId ? bookingService.active(controller.signal) : Promise.resolve(null)])
      .then(([data, active]) => {
        if (controller.signal.aborted) return
        setCatalog(data)
        acceptHold(active)
        const showtime = data.showtimes.find(item => item.id === active?.showtimeId)
        if (showtime) setChoice({ movieId: showtime.movieId, theaterId: showtime.theaterId, showtimeId: showtime.id })
        else setChoice(previous => {
          const selected = data.showtimes.find(item => item.id === previous.showtimeId)
          return selected ? { movieId: selected.movieId, theaterId: selected.theaterId, showtimeId: selected.id } : previous
        })
      }).catch(failure => { if (!controller.signal.aborted) setError(failure.message) })
    fetchFnbMenu().then(data => {
      if (!controller.signal.aborted) { setMenu(data); setMenuError('') }
    }).catch(failure => { if (!controller.signal.aborted) setMenuError(failure.message) })
    return () => controller.abort()
  }, [userId, checking, reload])

  useEffect(() => {
    if (!hasHold) return
    const timer = setInterval(() => setClock(performance.now()), 1000)
    return () => clearInterval(timer)
  }, [hasHold])

  const seconds = remainingSeconds(hold, Math.max(0, clock - (hold?.receivedAt ?? clock)))
  const activeHold = hold && hold.showtimeId === choice.showtimeId && seconds > 0 ? hold : null
  const selectedMovie = catalog?.movies.find(item => item.id === choice.movieId)
  const selectedTheater = catalog?.theaters.find(item => item.id === choice.theaterId)
  const selectedShowtime = catalog?.showtimes.find(item => item.id === choice.showtimeId)
  const seatMap = seats?.showtimeId === choice.showtimeId ? seats.seats : null
  const fnbItems = useMemo(() => [
    ...menu.items.map(item => ({ ...item, id: item.foodid, type: 'food', name: item.itemname })),
    ...menu.combos.map(item => ({ ...item, id: item.comboid, type: 'combo', name: item.comboname })),
  ], [menu])
  let stage = steps.some(item => item.key === step) ? step : 'movie'
  if (stage !== 'movie' && !selectedMovie) stage = 'movie'
  if (['showtime', 'seats', 'fnb', 'review'].includes(stage) && !selectedTheater) stage = selectedMovie ? 'theater' : 'movie'
  if (['seats', 'fnb', 'review'].includes(stage) && !selectedShowtime) stage = 'showtime'
  if (['fnb', 'review'].includes(stage) && !activeHold) stage = 'seats'
  const currentIndex = steps.findIndex(item => item.key === stage)
  const locked = busy || pending !== null

  useEffect(() => {
    if (stage === 'showtime' || stage === 'seats') ensureCsrfToken().catch(() => {})
  }, [stage])

  useEffect(() => {
    if (!catalog || stage !== 'seats' || !choice.showtimeId) return
    const controller = new AbortController()
    let polling = false
    async function load() {
      if (document.hidden || polling || busyRef.current || pendingRef.current) return
      polling = true
      const version = mutationVersion.current
      try {
        const [map, active] = await Promise.all([
          bookingService.seats(choice.showtimeId, controller.signal),
          userId ? bookingService.active(controller.signal) : Promise.resolve(null),
        ])
        if (controller.signal.aborted || busyRef.current || pendingRef.current || version !== mutationVersion.current) return
        setSeats({ ...map, showtimeId: choice.showtimeId })
        if (holdRef.current && !active) setError('Đơn giữ chỗ đã kết thúc hoặc hết hạn. Bạn có thể chọn ghế lại.')
        acceptHold(active)
        if (active && active.showtimeId !== choice.showtimeId) {
          setError('Bạn có đơn đang giữ ở suất khác. Hãy tải lại để tiếp tục đơn đó.')
        }
      } catch (failure) {
        if (!controller.signal.aborted) setError(failure.message)
      } finally { polling = false }
    }
    load()
    const timer = setInterval(load, 8000)
    window.addEventListener('focus', load)
    document.addEventListener('visibilitychange', load)
    return () => {
      controller.abort(); clearInterval(timer)
      window.removeEventListener('focus', load)
      document.removeEventListener('visibilitychange', load)
    }
  }, [catalog, stage, choice.showtimeId, userId, refresh])

  async function runAction(action) {
    if (busyRef.current) return false
    busyRef.current = true
    mutationVersion.current += 1
    pendingRef.current = true
    setBusy(true); setPending(action); setError('')
    try {
      const data = action.type === 'cancel'
        ? await bookingService.cancel(action.code)
        : action.type === 'confirm' ? await bookingService.confirm(action.code) : await bookingService.hold(action.data, action.code, action.key)
      acceptHold(data)
      setPending(null); pendingRef.current = false
      if (action.type === 'confirm' && data.bookingStatus === 'Confirmed') navigate('/dashboard/my-tickets')
      else if (data.bookingStatus !== 'Held' && action.type !== 'cancel') setError('Thời gian giữ ghế đã hết. Vui lòng chọn lại.')
      else if (action.advanceTo && data.bookingStatus === 'Held') navigate('/dashboard/bookings/' + action.advanceTo)
      return true
    } catch (failure) {
      setError(failure.message)
      if (failure.status !== 0 && failure.status < 500) {
        setPending(null); pendingRef.current = false
      }
      return false
    } finally {
      busyRef.current = false
      mutationVersion.current += 1
      setBusy(false)
      setRefresh(value => value + 1)
    }
  }

  async function changeChoice(key, value) {
    if (locked) return
    const next = { movieId: 'theater', theaterId: 'showtime', showtimeId: 'seats' }[key]
    if (choice[key] === value) { navigate('/dashboard/bookings/' + next); return }
    if (hold && seconds > 0) {
      if (!window.confirm('Đổi lựa chọn sẽ hủy các ghế đang giữ. Bạn muốn tiếp tục?')) return
      if (!await runAction({ type: 'cancel', code: hold.bookingCode })) return
    }
    setHold(null); setSeats(null); setError('')
    setChoice(previous => key === 'movieId' ? { ...emptyChoice, movieId: value }
      : key === 'theaterId' ? { ...previous, theaterId: value, showtimeId: null }
        : { ...previous, showtimeId: value })
    navigate('/dashboard/bookings/' + next)
  }

  async function updateSeats(seatId) {
    if (locked || !user) return
    if (hold && seconds <= 0) { setHold(null); setError('Đã hết 10 phút giữ ghế. Vui lòng chọn ghế lại.'); return }
    const selectedIds = activeHold?.seats.map(item => item.id) || []
    const seat = seats?.seats?.find(item => item.id === seatId)
    let group = [seatId]
    if (seat?.category?.trim().toLocaleLowerCase('vi') === 'ghế đôi') {
      const partnerNumber = seat.number % 2 ? seat.number + 1 : seat.number - 1
      const partner = seats.seats.find(item => item.row === seat.row && item.number === partnerNumber && item.category?.trim().toLocaleLowerCase('vi') === 'ghế đôi')
      if (!partner || (partner.status !== 'Available' && !selectedIds.includes(partner.id))) { setError('Ghế đôi bên cạnh không còn trống. Vui lòng chọn cặp khác.'); return }
      group = [seatId, partner.id]
    }
    const seatIds = selectedIds.includes(seatId) ? selectedIds.filter(id => !group.includes(id)) : [...new Set([...selectedIds, ...group])]
    if (!seatIds.length && activeHold) {
      await runAction({ type: 'cancel', code: activeHold.bookingCode })
      return
    }
    await runAction({ type: 'hold', key: crypto.randomUUID(), code: activeHold?.bookingCode, advanceTo: selectedIds.includes(seatId) ? null : 'fnb',
      data: { showtimeId: choice.showtimeId, seatIds, fnbItems: activeHold?.fnbItems.map(({ type, itemId, quantity }) => ({ type, itemId, quantity })) || [] } })
  }

  async function updateFnb(item, quantity) {
    if (locked || !activeHold) return
    const items = activeHold.fnbItems.filter(row => row.type !== item.type || row.itemId !== item.id)
      .map(({ type, itemId, quantity: count }) => ({ type, itemId, quantity: count }))
    if (quantity > 0) items.push({ type: item.type, itemId: item.id, quantity })
    await runAction({ type: 'hold', key: crypto.randomUUID(), code: activeHold.bookingCode,
      data: { showtimeId: choice.showtimeId, seatIds: activeHold.seats.map(seat => seat.id), fnbItems: items } })
  }

  function move(index) {
    if (!locked && steps[index]) navigate('/dashboard/bookings/' + steps[index].key)
  }

  if (!catalog) return <section className="booking-page booking-stage"><h1>Đặt vé xem phim</h1><p role={error ? 'alert' : 'status'}>{error || 'Đang tải phim và lịch chiếu…'}</p>{error && <button onClick={() => { setError(''); setReload(value => value + 1) }}>Thử lại</button>}</section>

  return <section className="booking-page">
    <header className="booking-heading"><div><span className="section-eyebrow">BOOK A MOVIE</span><h1>Đặt vé xem phim<span className="heading-dot">.</span></h1><p>Chọn ghế để giữ chỗ tối đa 10 phút cho đúng suất chiếu của bạn.</p></div>
      {hold && <span className="booking-preview" role="timer" aria-label="Thời gian giữ ghế còn lại">{seconds ? 'Còn ' + formatCountdown(seconds) : 'Đã hết hạn giữ ghế'}</span>}
    </header>
    {error && <div className="booking-message" role="alert">{error}{pending && <button disabled={busy} onClick={() => runAction(pending)}>Kiểm tra lại yêu cầu</button>}</div>}
    {hold && seconds <= 0 && <div className="booking-message" role="alert">Ghế đã hết thời gian giữ và có thể được người khác chọn.<button disabled={locked} onClick={() => { setHold(null); setRefresh(value => value + 1) }}>Chọn lại ghế</button></div>}
    {!catalog.showtimes.length && <div className="booking-message">Hiện chưa có suất chiếu mở bán.{user?.isAdmin && <Link to="/dashboard/showtimes">Tạo lịch chiếu</Link>}</div>}
    {hold && seconds > 0 && <div className="booking-hold-status">Mã giữ chỗ: <strong>{hold.bookingCode}</strong> · Đổi ghế hoặc bỏng nước không gia hạn thời gian.<button disabled={locked} onClick={() => { if (window.confirm('Hủy đơn và nhả tất cả ghế đang giữ?')) runAction({ type: 'cancel', code: hold.bookingCode }) }}>Hủy giữ chỗ</button></div>}
    <BookingFlow step={stage} steps={steps} currentIndex={currentIndex} choice={choice} hold={activeHold}
      movies={catalog.movies} theaters={catalog.theaters} showtimes={catalog.showtimes} seats={seatMap}
      fnbItems={fnbItems} menuError={menuError} selectedMovie={selectedMovie} selectedTheater={selectedTheater}
      selectedShowtime={selectedShowtime} currency={currency} locked={locked} user={user} countdown={formatCountdown(seconds)}
      saving={busy} pendingSeatIds={busy && pending?.type === 'hold' ? pending.data.seatIds : null}
      pendingFnbItems={busy && pending?.type === 'hold' ? pending.data.fnbItems : null}
      onChoice={changeChoice} onSeat={updateSeats} onFnb={updateFnb}
      onConfirm={() => { if (activeHold) runAction({ type: 'confirm', code: activeHold.bookingCode }) }}
      onStep={index => { if (index <= currentIndex) move(index) }}
      onNext={() => move(currentIndex + 1)} onPrevious={() => move(currentIndex - 1)} />
  </section>
}
