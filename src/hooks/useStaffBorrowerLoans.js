import { useRef, useState } from "react";
import { api } from "../api";
import { sortLoansByCheckoutDate } from "../utils/loanDisplay.mjs";

export function useStaffBorrowerLoans({ history }) {
  const [borrowerId, setBorrowerId] = useState("");
  const [result, setResult] = useState(null);
  const latest = useRef(0);

  function handleChange(event) {
    latest.current++;
    setBorrowerId(event.target.value);
    setResult(null);
  }

  async function handleSubmit(event) {
    event.preventDefault();
    const request = ++latest.current;
    if (!/^[1-9][0-9]*$/.test(borrowerId)) {
      setResult({ message: "Enter a positive user ID." });
      return;
    }

    setResult({ message: "Loading..." });
    try {
      const path = history ? "/loans/borrower/history" : "/loans/borrower";
      const loans = await api(path + "/" + borrowerId);
      if (request !== latest.current) return;
      if (!loans.length) {
        setResult({
          message: history
            ? "User does not have any loan history."
            : "User does not have any active loans.",
        });
        return;
      }

      const equipment = await api("/equipment");
      if (request !== latest.current) return;
      setResult({ loans: sortLoansByCheckoutDate(loans), equipment });
    } catch (error) {
      if (request === latest.current) setResult({ message: error.message });
    }
  }

  return {
    borrowerId,
    handleChange,
    handleSubmit,
    submitted: result !== null,
    message: result?.message,
    sortedLoans: result?.loans ?? [],
    equipment: result?.equipment ?? [],
  };
}
