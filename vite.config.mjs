import react from "@vitejs/plugin-react";
import { defineConfig } from "vite";

export default defineConfig({
  plugins: [react()],
  server: {
    proxy: {
      // Laravel API requests.
      "/api": {
        target: "http://127.0.0.1:8000",
        changeOrigin: true,
      },

      // Laravel Sanctum CSRF cookie initialization.
      "/sanctum": {
        target: "http://127.0.0.1:8000",
        changeOrigin: true,
      },
      "/loans": {
        target: "http://localhost:3000",
        changeOrigin: true,
      },
    },
  },
});
