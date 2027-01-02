<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Queries\Storage;

use App\Domains\Organization\Application\Data\Storage\ListStorageFilesData;
use App\Domains\Organization\Domain\Enums\StorageNature;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Arquivos do filtro, do maior para o menor, e a composição do espaço da conta inteira. */
final readonly class ListStorageFilesQuery
{
    public function __construct(private StorageFilesQuery $files, private UnregisteredFilesQuery $unregistered) {}

    /** @return array{rows:LengthAwarePaginator<array-key,array<string,mixed>>,usage:list<array<string,mixed>>} */
    public function execute(int $accountId, ListStorageFilesData $filters): array
    {
        $needle = '%'.addcslashes($filters->search, '%_\\').'%';
        /** @var LengthAwarePaginator<array-key,array<string,mixed>> $rows */
        $rows = $this->files->execute($accountId)
            ->leftJoin('companies as company', 'company.id', '=', 'file.company_id')
            ->leftJoin('users as author', 'author.id', '=', 'file.uploaded_by')
            ->leftJoin('financial_entries as entry', 'entry.id', '=', 'file.entry_id')
            ->when($filters->nature !== null, fn (Builder $query) => $query->where('file.nature', $filters->nature?->value))
            ->when($filters->search !== '', fn (Builder $query) => $query->whereLike('file.name', $needle))
            ->when($filters->sort === 'recent', fn (Builder $query) => $query->orderByDesc('file.created_at'))
            ->when($filters->sort === 'name', fn (Builder $query) => $query->orderBy('file.name'))
            ->orderByDesc('file.bytes')->orderBy('file.nature')->orderBy('file.id')
            ->select(['file.*', 'company.name as company', 'author.name as author', 'entry.number as entry_number', 'entry.direction'])
            ->selectSub(DB::table('financial_installments')->whereColumn('entry_id', 'file.entry_id')->selectRaw('min(id)'), 'installment_id')
            ->paginate($filters->perPage)->withQueryString()->through($this->row(...));

        return ['rows' => $rows, 'usage' => $this->usage($accountId)];
    }

    /** @return array<string,mixed> */
    private function row(\stdClass $row): array
    {
        $nature = StorageNature::from($row->nature);

        return [
            'key' => $row->nature.'-'.$row->id, 'nature' => $row->nature, 'nature_label' => $nature->label(),
            'name' => filled($row->name) ? $row->name : "Imagem de {$row->width} x {$row->height} px",
            'bytes' => (int) $row->bytes, 'company' => $row->company, 'author' => $row->author,
            'created_at' => substr((string) $row->created_at, 0, 10),
            'entry' => $row->entry_id === null ? null : [
                'number' => (int) $row->entry_number, 'direction' => $row->direction, 'installment_id' => (int) $row->installment_id,
            ],
        ];
    }

    /** @return list<array{nature:string,label:string,files:int,bytes:int}> Do maior para o menor, só o que ocupa espaço */
    private function usage(int $accountId): array
    {
        $found = $this->files->execute($accountId)->groupBy('file.nature')
            ->select('file.nature')->selectRaw('count(*) as files, sum(file.bytes) as bytes')->get()
            ->map(static fn (\stdClass $row): array => [
                'nature' => (string) $row->nature, 'label' => StorageNature::from($row->nature)->label(),
                'files' => (int) $row->files, 'bytes' => (int) $row->bytes,
            ]);
        $unregistered = $this->unregistered->execute($accountId);
        if ($unregistered['files'] > 0) {
            $nature = StorageNature::Unregistered;
            $found->push(['nature' => $nature->value, 'label' => $nature->label(), ...$unregistered]);
        }

        return array_values($found->sortByDesc('bytes')->all());
    }
}
