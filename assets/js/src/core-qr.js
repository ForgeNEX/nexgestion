import QRCode from "qrcode";

(function initCoreQr(global) {
  const CoreQr = {
    async renderToCanvas(canvas, text, opts = {}) {
      if (!canvas) throw new Error("Canvas requerido");
      const value = String(text || "").trim();
      if (!value) throw new Error("Texto QR vacío");
      const width = Number(opts.width || 240);
      const margin = Number(opts.margin ?? 1);
      const colorDark = String(opts.colorDark || "#111827");
      const colorLight = String(opts.colorLight || "#ffffff");
      return QRCode.toCanvas(canvas, value, {
        width,
        margin,
        errorCorrectionLevel: "M",
        color: { dark: colorDark, light: colorLight },
      });
    },
  };

  global.CoreQr = CoreQr;
})(window);
