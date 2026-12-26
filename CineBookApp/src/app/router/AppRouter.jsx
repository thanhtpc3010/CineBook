import { BrowserRouter, Navigate, Outlet, Route, Routes, useLocation } from 'react-router-dom'
import { useAuth } from '../../auth/auth.context'
import AuthContainer from '../../containers/auth/auth.container'
import AdminLayout from '../../layout/admin/admin.layout'
import DashboardContainer from '../../containers/dashboard/dashboard.container'
import MasterDataContainer from '../../containers/master-data/master-data.database.container'
import BookingContainer from '../../containers/booking/booking.container'
import UsersContainer from '../../containers/users/users.container'
import PromotionsContainer from '../../containers/promotions/promotions.container'
import MembershipContainer from '../../containers/membership/membership.container'
import FnbContainer from '../../containers/fnb/fnb.container'
import ShowtimesContainer from '../../containers/showtimes/showtimes.container'
import MyTicketsContainer from '../../containers/booking/my-tickets.container'
function GuestRoute({ mode }) {
  const { user, checking } = useAuth()
  const location = useLocation()
  const returnTo = new URLSearchParams(location.search).get('returnTo')
  if (checking) return <div className="route-status" role="status">Đang kiểm tra phiên đăng nhập…</div>
  return user ? <Navigate to={returnTo?.startsWith('/dashboard/bookings/') ? returnTo : '/dashboard'} replace /> : <AuthContainer key={mode} mode={mode} />
}
function BookingRoute() {
  const { user, checking } = useAuth()
  const location = useLocation()
  const pathname = location.pathname.replace(/\/$/, '') === '/dashboard/bookings' ? '/dashboard/bookings/movie' : location.pathname
  const returnTo = pathname + location.search + location.hash
  if (checking) return <div className="route-status" role="status">Đang kiểm tra phiên đăng nhập…</div>
  if (!user) return <Navigate to={'/login?returnTo=' + encodeURIComponent(returnTo)} replace />
  if (pathname !== location.pathname) return <Navigate to={returnTo} replace />
  return <Outlet />
}
function AdminRoute({ children }) {
  const { user, checking } = useAuth()
  if (checking) return <div className="route-status">Đang kiểm tra quyền truy cập…</div>
  if (!user) return <Navigate to="/login" replace />
  return user.isAdmin ? children : <Navigate to="/dashboard/overview" replace />
}
export default function AppRouter() {
  return <BrowserRouter><Routes>
    <Route path="/" element={<Navigate to="/dashboard" replace />} />
    <Route path="/login" element={<GuestRoute mode="login" />} />
    <Route path="/register" element={<GuestRoute mode="register" />} />
    {/* Temporary public workspace. Add backend RBAC and route guards when auth is ready. */}
    <Route path="/dashboard" element={<AdminLayout />}>
      <Route index element={<Navigate to="overview" replace />} />
      <Route path="master-data" element={<AdminRoute><Navigate to="theaters" replace /></AdminRoute>} />
      <Route path="master-data/promotions" element={<AdminRoute><PromotionsContainer /></AdminRoute>} />
      <Route path="master-data/membership" element={<AdminRoute><MembershipContainer /></AdminRoute>} />
      <Route path="master-data/:catalog" element={<AdminRoute><MasterDataContainer /></AdminRoute>} />
      <Route path="users" element={<AdminRoute><UsersContainer /></AdminRoute>} />
      <Route path="showtimes" element={<ShowtimesContainer />} />
      <Route path="fnb" element={<FnbContainer />} />
      <Route path="bookings" element={<BookingRoute />}>
        <Route path=":step" element={<BookingContainer />} />
      </Route>
      <Route path="my-tickets" element={<MyTicketsContainer />} />
      <Route path=":module" element={<DashboardContainer />} />
    </Route>
    <Route path="*" element={<Navigate to="/dashboard" replace />} />
  </Routes></BrowserRouter>
}
