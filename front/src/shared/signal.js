// Sans dependance au DOM ni a la config : utilisable par le client API et par les appels externes (IGN).

/** Signal de l'appelant + delai maximal. */
export function buildSignal(callerSignal, timeoutMs) {
  const signals = [];
  if (callerSignal) signals.push(callerSignal);
  if (timeoutMs > 0) {
    if (typeof AbortSignal.timeout === "function") {
      signals.push(AbortSignal.timeout(timeoutMs));
    } else {
      const ctrl = new AbortController();
      setTimeout(() => ctrl.abort(new DOMException("Timeout", "TimeoutError")), timeoutMs);
      signals.push(ctrl.signal);
    }
  }
  if (signals.length <= 1) return signals[0];
  if (typeof AbortSignal.any === "function") return AbortSignal.any(signals);

  const ctrl = new AbortController();
  for (const s of signals) {
    if (s.aborted) {
      ctrl.abort(s.reason);
      break;
    }
    s.addEventListener("abort", () => ctrl.abort(s.reason), { once: true });
  }
  return ctrl.signal;
}
