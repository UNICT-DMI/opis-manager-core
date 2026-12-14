<?php

namespace App\Http\Controllers;

use App\Models\DocenteFoto;
use App\Models\Insegnamento;
use App\Support\DocenteName;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Http\Resources\DocenteInsegnamento;
use Symfony\Component\HttpFoundation\Response;

class DocenteController extends Controller
{
    /**
     * Chiave della cache contenente l'elenco dei docenti raggruppati.
     *
     * @var string
     */
    public const CACHE_KEY = 'docenti.index';

    /**
     * I docenti cambiano solo con l'importazione di nuovi dati.
     *
     * @var int
     */
    private const CACHE_TTL_SECONDS = 86400;

    /**
     * Ritorna l'elenco dei docenti, ottenuto raggruppando le varianti
     * del campo docente degli insegnamenti.
     *
     * @return Response
     */
    public function index(): Response
    {
        $foto = DocenteFoto::pluck('foto_url', 'docente');

        $docenti = array_map(function (array $docente) use ($foto) {
            return [
                'id'                => $docente['id'],
                'nome'              => $docente['nome'],
                'varianti'          => array_keys($docente['varianti']),
                'anni'              => $docente['anni'],
                'n_insegnamenti'    => $docente['n_insegnamenti'],
                'foto'              => $foto[$docente['id']] ?? null,
            ];
        }, array_values(self::docenti()));

        return response()->json($docenti);
    }

    /**
     * Ritorna il docente con tutti i suoi insegnamenti, ciascuno con il
     * relativo corso di studi e dipartimento.
     *
     * @param  string $id
     * @return Response
     */
    public function insegnamenti(string $id): Response
    {
        $docente = self::docenti()[$id] ?? null;

        if ($docente === null)
            abort(404);

        $insegnamenti = Insegnamento::whereIn('docente', array_keys($docente['varianti']))
            ->with(['corsoDiStudi.dipartimento', 'schedeOpis'])
            ->orderBy('anno_accademico', 'desc')
            ->orderBy('nome')
            ->get();

        return response()->json([
            'id'            => $docente['id'],
            'nome'          => $docente['nome'],
            'varianti'      => array_keys($docente['varianti']),
            'foto'          => optional(DocenteFoto::find($id))->foto_url,
            'insegnamenti'  => DocenteInsegnamento::collection($insegnamenti)->resolve(),
        ]);
    }

    /**
     * Docenti indicizzati per id, ordinati per nome.
     *
     * @return array
     */
    public static function docenti(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function () {
            // MySQL's utf8mb4_unicode_ci would merge spellings differing only in case,
            // losing the mixed-case ones that tell surname and name apart
            $docente = DB::getDriverName() === 'mysql' ? 'docente COLLATE utf8mb4_bin' : 'docente';

            $rows = Insegnamento::query()
                ->selectRaw("$docente as docente, anno_accademico, count(*) as totale")
                ->whereNotNull('docente')
                ->groupByRaw("$docente, anno_accademico")
                ->get();

            $docenti = [];
            foreach ($rows as $row) {
                $key = DocenteName::key($row->docente);
                if ($key === null)
                    continue;

                $id = DocenteName::slug($key);
                if (!isset($docenti[$id]))
                    $docenti[$id] = ['id' => $id, 'varianti' => [], 'anni' => [], 'n_insegnamenti' => 0];

                $docenti[$id]['varianti'][$row->docente][] = $row->anno_accademico;
                $docenti[$id]['anni'][$row->anno_accademico] = true;
                $docenti[$id]['n_insegnamenti'] += (int) $row->totale;
            }

            foreach ($docenti as $id => $docente) {
                $anni = array_keys($docente['anni']);
                sort($anni, SORT_STRING);

                $docenti[$id]['anni'] = $anni;
                $docenti[$id]['nome'] = DocenteName::displayName($docente['varianti']);
            }

            uasort($docenti, function (array $a, array $b) {
                return strcmp($a['nome'], $b['nome']);
            });

            return $docenti;
        });
    }
}
