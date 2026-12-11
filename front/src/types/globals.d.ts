// Globales posees par des scripts classiques avant les modules (lues par core/config.js et LeafletMap.js).
interface Window {
  DAYOUT_CONFIG?: { apiBaseUrl?: string };
  /** Leaflet 1.9.4 (UMD, index.html) ; absent hors ligne ou bloque. */
  L?: any;
  /** API Barcode Detection : Chrome Android, absente d'iOS et de Firefox (pas encore dans lib.dom). */
  BarcodeDetector: {
    new (options: { formats: string[] }): { detect(source: CanvasImageSource): Promise<{ rawValue: string }[]> };
    getSupportedFormats(): Promise<string[]>;
  };
}
