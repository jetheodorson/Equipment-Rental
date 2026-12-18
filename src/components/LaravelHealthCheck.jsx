import { useEffect } from "react";
import { laravelApi } from "../api";

/**
 * Verifies communication between React and Laravel during development.
 *
 * Requests are forwarded through the Vite development proxy
 * to the Laravel Docker container on port 8000.
 *
 * This component does not render any visible interface elements.
 */
export default function LaravelHealthCheck() {
  useEffect(() => {
    // Ignore responses received after the component unmounts.
    let active = true;

    /**
     * Request Laravel's health endpoint and verify that the
     * expected JSON response is returned.
     */
    async function checkLaravelConnection() {
      try {
        const data = await laravelApi("/health");

        if (!active) return;

        // Confirm the response originated from the Laravel backend.
        if (data?.backend !== "Laravel" || data?.status !== "up") {
          throw new Error("Unexpected Laravel health response.");
        }

        console.info("Laravel API connected successfully:", data);
      } catch (error) {
        // Report connectivity failures without interrupting React.
        if (active) {
          console.error("Laravel API connection failed:", error);
        }
      }
    }

    checkLaravelConnection();

    // Prevent stale responses from being processed after unmounting.
    return () => {
      active = false;
    };
  }, []);

  // Diagnostics are reported through the browser console only.
  return null;
}
