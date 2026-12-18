/* KA Video Editor: nhận dạng giọng nói (Whisper) chạy ngay trong trình duyệt, không gửi âm thanh đi đâu.
 * Thư viện transformers.js tải từ jsDelivr, mô hình tải từ Hugging Face lần đầu rồi trình duyệt giữ lại (Cache Storage).
 * Nhận: {type:'run', id, model, lang, audio: Float32Array 16 kHz mono}
 * Gửi: {type:'progress'|'status'|'result'|'error', ...}
 */
// Thư viện transformers.js lấy từ CDN jsDelivr (bản cố định), không đưa vào kho mã.
import { pipeline, env } from 'https://cdn.jsdelivr.net/npm/@huggingface/transformers@4.3.2/dist/transformers.min.js';

env.allowLocalModels = false;
env.useBrowserCache = true;

const cache = {};
async function load(model, onProgress) {
  if (cache[model]) return cache[model];
  const tryLoad = async (device) => pipeline('automatic-speech-recognition', model, {
    device,
    dtype: device === 'webgpu' ? { encoder_model: 'fp32', decoder_model_merged: 'q4' } : 'q8',
    progress_callback: onProgress,
  });
  let asr = null, device = 'wasm';
  if (self.navigator && self.navigator.gpu) {
    try {
      const ad = await self.navigator.gpu.requestAdapter();
      if (ad) { asr = await tryLoad('webgpu'); device = 'webgpu'; }
    } catch (e) { asr = null; }
  }
  if (!asr) { asr = await tryLoad('wasm'); device = 'wasm'; }
  cache[model] = { asr, device };
  return cache[model];
}

self.onmessage = async (ev) => {
  const msg = ev.data || {};
  if (msg.type !== 'run') return;
  const files = {};
  try {
    self.postMessage({ type: 'status', id: msg.id, text: 'Đang tải mô hình AI (lần đầu mất 1–3 phút, lần sau dùng ngay)…' });
    const { asr, device } = await load(msg.model, (p) => {
      if (p.status === 'progress' && p.file && p.total) {
        files[p.file] = [p.loaded || 0, p.total];
        let a = 0, b = 0;
        Object.values(files).forEach(([x, y]) => { a += x; b += y; });
        self.postMessage({ type: 'progress', id: msg.id, phase: 'download', loaded: a, total: b });
      }
    });
    self.postMessage({ type: 'status', id: msg.id, text: 'AI đang nghe và chép lời (' + (device === 'webgpu' ? 'card đồ hoạ' : 'CPU') + ')…' });
    const out = await asr(msg.audio, {
      language: msg.lang || 'vietnamese',
      task: 'transcribe',
      return_timestamps: true,
      chunk_length_s: 30,
      stride_length_s: 5,
    });
    self.postMessage({ type: 'result', id: msg.id, text: out.text || '', chunks: out.chunks || [] });
  } catch (e) {
    self.postMessage({ type: 'error', id: msg.id, error: String((e && e.message) || e) });
  }
};
