import { useRef, useState } from "react";
import { Navigate } from "react-router-dom";

import { useUser } from "./context/UserContext";
import { login } from "./authService.mjs";
import { getAuthErrorMessage } from "./authErrors.mjs";
import { Message, LoadingState } from "./components/Feedback";

export default function Login() {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [message, setMessage] = useState("");
  const [submitting, setSubmitting] = useState(false);

  const submissionPending = useRef(false);

  const { user, setUser, loading, setAuthMessage } = useUser();

  // Wait for existing session restoration.
  if (loading) {
    return <LoadingState>Checking session...</LoadingState>;
  }

  // Redirect authenticated users to their landing page.
  if (user) {
    return <Navigate to="/" replace />;
  }

  async function handleSubmit(event) {
    event.preventDefault();

    // Prevent concurrent authentication attempts.
    if (submissionPending.current) {
      return;
    }

    submissionPending.current = true;
    setSubmitting(true);
    setMessage("");
    setAuthMessage("");

    try {
      const data = await login(email.trim(), password);

      setUser(data.user);
    } catch (error) {
      setMessage(getAuthErrorMessage(error.status, "login"));
    } finally {
      setPassword("");
      submissionPending.current = false;
      setSubmitting(false);
    }
  }

  return (
    <main className="page-container">
      <h1>Login</h1>

      {message && <Message type="error">{message}</Message>}

      <form onSubmit={handleSubmit} aria-busy={submitting}>
        <div>
          <label htmlFor="login-email">Email</label>
          <input
            id="login-email"
            name="email"
            type="email"
            autoComplete="username"
            placeholder="Email"
            value={email}
            onChange={(event) => setEmail(event.target.value)}
            disabled={submitting}
            required
          />
        </div>

        <div>
          <label htmlFor="login-password">Password</label>
          <input
            id="login-password"
            name="password"
            type="password"
            autoComplete="current-password"
            placeholder="Password"
            value={password}
            onChange={(event) => setPassword(event.target.value)}
            disabled={submitting}
            required
          />
        </div>

        <button type="submit" disabled={submitting}>
          {submitting ? "Logging in..." : "Login"}
        </button>
      </form>
    </main>
  );
}
