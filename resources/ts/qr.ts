import QRCode from 'qrcode';
declare global { interface Window { plutoQr?: (el: HTMLCanvasElement | null, text: string) => void } }
window.plutoQr = (el, text) => { if (el) QRCode.toCanvas(el, text, { width: 200, margin: 1 }); };
