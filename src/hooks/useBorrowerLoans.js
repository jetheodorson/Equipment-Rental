import { useEffect, useState } from "react";
import { api } from "../api";
import { useUser } from "../context/UserContext";

// Both borrower views use the same session-scoped collection. The account ID
// only isolates React state and is never sent as a request parameter.
export function useBorrowerLoans() {
  const { user } = useUser();
  const accountId = user?.role === "borrower" ? user.id : null;
  const [result, setResult] = useState(null);

  useEffect(() => {
    if (accountId == null) return;
    let cancelled = false;

    async function load() {
      try {
        const data = await api("/loans/my");
        if (!Array.isArray(data?.loans))
          throw new Error("Failed to fetch loans");
        if (!cancelled) {
          setResult({ accountId, loans: data.loans, message: data.message });
        }
      } catch (error) {
        if (!cancelled) {
          setResult({
            accountId,
            error: error.message || "Failed to fetch loans",
          });
        }
      }
    }

    load();
    return () => {
      cancelled = true;
    };
  }, [accountId]);

  return result?.accountId === accountId ? result : {};
}
