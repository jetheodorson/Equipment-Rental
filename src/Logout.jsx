import { useLogout } from "./hooks/useLogout";

export default function Logout() {
  const { handleLogout, loggingOut } = useLogout();

  return (
    <main className="page-container">
      <h1>Logout</h1>

      <button type="button" onClick={handleLogout} disabled={loggingOut}>
        {loggingOut ? "Logging out..." : "Log out"}
      </button>
    </main>
  );
}
