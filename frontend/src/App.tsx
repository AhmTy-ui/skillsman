import { BrowserRouter, Route, Routes } from 'react-router-dom';
import { AuthProvider } from './auth/AuthContext';
import { RequireAuth } from './auth/guards';
import { Layout } from './components/Layout';
import { Account, Notifications } from './pages/account/Account';
import { AccountsAdmin } from './pages/admin/Accounts';
import { AdminOverview, MfaPage, StaffBooking } from './pages/admin/Admin';
import { CasesQueue } from './pages/admin/Cases';
import { VerificationQueue, VerificationReview } from './pages/admin/Verifications';
import { ForgotPassword, Login, Register, ResetPassword } from './pages/auth/AuthPages';
import { BookingDetail, BookingsList } from './pages/bookings/Bookings';
import { RequestNew } from './pages/customer/RequestNew';
import { RequestDetail, RequestsList } from './pages/customer/Requests';
import { InboxDetail, ProviderInbox } from './pages/provider/Inbox';
import { ProviderApply, ProviderDashboard, ProviderProfileEditor } from './pages/provider/Provider';
import { ProviderVerification } from './pages/provider/Verification';
import { Help, NotFound } from './pages/public/Help';
import { Home } from './pages/public/Home';
import { ProviderPublic } from './pages/public/ProviderPublic';
import { ProviderSearch } from './pages/public/ProviderSearch';

const STAFF = ['support', 'verifier', 'admin'] as const;

export function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <Routes>
          <Route element={<Layout />}>
            {/* Public */}
            <Route index element={<Home />} />
            <Route path="providers" element={<ProviderSearch />} />
            <Route path="providers/:id" element={<ProviderPublic />} />
            <Route path="login" element={<Login />} />
            <Route path="register" element={<Register />} />
            <Route path="password/forgot" element={<ForgotPassword />} />
            <Route path="password/reset" element={<ResetPassword />} />
            <Route path="help" element={<Help />} />

            {/* Any signed-in user */}
            <Route path="account" element={<RequireAuth><Account /></RequireAuth>} />
            <Route path="notifications" element={<RequireAuth><Notifications /></RequireAuth>} />
            <Route path="requests" element={<RequireAuth><RequestsList /></RequireAuth>} />
            <Route path="requests/new" element={<RequireAuth><RequestNew /></RequireAuth>} />
            <Route path="requests/:id" element={<RequireAuth><RequestDetail /></RequireAuth>} />
            <Route path="bookings" element={<RequireAuth><BookingsList as="customer" /></RequireAuth>} />
            <Route path="bookings/:id" element={<RequireAuth><BookingDetail /></RequireAuth>} />
            <Route path="provider/apply" element={<RequireAuth><ProviderApply /></RequireAuth>} />

            {/* Provider */}
            <Route path="provider" element={<RequireAuth roles={['provider']}><ProviderDashboard /></RequireAuth>} />
            <Route path="provider/profile" element={<RequireAuth roles={['provider']}><ProviderProfileEditor /></RequireAuth>} />
            <Route path="provider/verification" element={<RequireAuth roles={['provider']}><ProviderVerification /></RequireAuth>} />
            <Route path="provider/requests" element={<RequireAuth roles={['provider']}><ProviderInbox /></RequireAuth>} />
            <Route path="provider/requests/:id" element={<RequireAuth roles={['provider']}><InboxDetail /></RequireAuth>} />
            <Route path="provider/jobs" element={<RequireAuth roles={['provider']}><BookingsList as="provider" /></RequireAuth>} />

            {/* Staff (the API additionally requires a recent MFA challenge) */}
            <Route path="admin" element={<RequireAuth roles={[...STAFF]}><AdminOverview /></RequireAuth>} />
            <Route path="admin/mfa" element={<RequireAuth roles={[...STAFF]}><MfaPage /></RequireAuth>} />
            <Route path="admin/verifications" element={<RequireAuth roles={['verifier', 'admin']}><VerificationQueue /></RequireAuth>} />
            <Route path="admin/verifications/:id" element={<RequireAuth roles={['verifier', 'admin']}><VerificationReview /></RequireAuth>} />
            <Route path="admin/cases" element={<RequireAuth roles={['support', 'admin']}><CasesQueue /></RequireAuth>} />
            <Route path="admin/bookings/:id" element={<RequireAuth roles={['support', 'admin']}><StaffBooking /></RequireAuth>} />
            <Route path="admin/accounts" element={<RequireAuth roles={['admin']}><AccountsAdmin /></RequireAuth>} />

            <Route path="*" element={<NotFound />} />
          </Route>
        </Routes>
      </AuthProvider>
    </BrowserRouter>
  );
}
