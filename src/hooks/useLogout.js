import { useNavigate } from "react-router-dom";
import { useUser } from "../context/UserContext";

/**
 * Coordinate logout navigation using shared authentication state.
 */
export function useLogout() {
  const { signOut, loggingOut } = useUser();
  const navigate = useNavigate();

  async function handleLogout(event) {
    event?.preventDefault();

    const completed = await signOut();

    if (completed) {
      navigate("/login", { replace: true });
    }
  }

  return { handleLogout, loggingOut };
}
