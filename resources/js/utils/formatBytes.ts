const units = [[1073741824, 'GB'], [1048576, 'MB']] as const;

export function formatBytes(bytes: number): string {
  const unit = units.find(([size]) => bytes >= size);
  if (unit) return `${(bytes / unit[0]).toFixed(1).replace('.', ',')} ${unit[1]}`;
  return bytes < 1024 ? `${bytes} B` : `${(bytes / 1024).toFixed(0)} KB`;
}
