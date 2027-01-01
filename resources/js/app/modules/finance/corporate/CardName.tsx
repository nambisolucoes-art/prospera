// O final identifica o cartão: quando falta espaço, ele desce de linha, e só o nome pode ser cortado.
export default function CardName({ name, prefix = '', note }: { name: string; prefix?: string; note?: string | null }) {
  const at = name.lastIndexOf(' final ');
  return <span className="card-name" title={[prefix + name, note].filter(Boolean).join(', ')}>
    <span>{prefix}{at < 0 ? name : name.slice(0, at)}</span>{at >= 0 && <span>{name.slice(at).trim()}</span>}</span>;
}
