<?php

namespace App\Console\Commands;

use DOMXPath;
use DOMDocument;
use App\Models\DocenteFoto;
use App\Support\DocenteName;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use App\Http\Controllers\DocenteController;

class ImportDocentiFoto extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'docenti:foto
        {--sito=* : Limita l\'importazione a questi siti (es. web.dmi.unict.it)}
        {--solo-mancanti : Salta i docenti che hanno già una foto}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Importa gli indirizzi delle foto dei docenti dai siti dei dipartimenti';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $docenti = DocenteController::docenti();
        $parole = array_map(function (string $id) {
            return explode('-', $id);
        }, array_combine(array_keys($docenti), array_keys($docenti)));
        $soloSiti = $this->option('sito');
        $visti = $this->option('solo-mancanti')
            ? array_fill_keys(DocenteFoto::pluck('docente')->all(), true)
            : [];

        $siti = [];
        foreach (config('docenti.foto.siti') as $sito) {
            $host = parse_url($sito['base'], PHP_URL_HOST);
            if (!$soloSiti || in_array($host, $soloSiti, true))
                $siti[$host] = $this->profili($sito);
        }

        $ids = $this->risolviNomi($siti, $docenti, $parole);

        foreach ($siti as $host => $profili) {
            $trovate = 0;
            $conosciuti = 0;

            foreach ($profili as $url => $nome) {
                $id = $ids[$nome];

                // only teachers in the OPIS data are worth a request, and none once a photo
                // is found: many are listed by more than one department
                if ($id === null || isset($visti[$id]))
                    continue;

                $conosciuti++;
                $xpath = $this->pagina($url);

                // a failed request says nothing about the photo: keep what is stored
                if ($xpath === null)
                    continue;

                $foto = $this->foto($xpath, $url);

                if ($foto === null) {
                    DocenteFoto::where('docente', $id)->where('profilo_url', $url)->delete();
                    continue;
                }

                // a teacher without a photo here may still have one on another site
                $visti[$id] = true;

                DocenteFoto::updateOrCreate(['docente' => $id], [
                    'nome'          => $nome,
                    'foto_url'      => $foto,
                    'profilo_url'   => $url,
                    'sito'          => $host,
                ]);
                $trovate++;
            }

            $this->info(sprintf(
                '%s: %d profili, %d docenti presenti nei dati OPIS, %d con foto',
                $host, count($profili), $conosciuti, $trovate
            ));
        }

        return 0;
    }

    /**
     * Docente di ogni nome elencato nei siti, o null se non è nei dati OPIS.
     *
     * Un nome con parole in più o in meno (secondi nomi) vale solo se nessun sito
     * elenca quel docente con il nome esatto e nessun altro nome elencato porta allo
     * stesso docente: altrimenti potrebbe essere un'altra persona.
     *
     * @param  array $siti     host => [url => nome]
     * @param  array $docenti
     * @param  array $parole   id => parole del nome di ogni docente
     * @return array nome => id|null
     */
    private function risolviNomi(array $siti, array $docenti, array $parole): array
    {
        $esatti = [];
        $parziali = [];
        $elencati = [];

        foreach ($siti as $profili) {
            foreach ($profili as $nome) {
                $key = DocenteName::key($nome);
                $id = $key === null ? null : DocenteName::slug($key);

                if ($id === null)
                    $esatti[$nome] = null;
                elseif (isset($docenti[$id]))
                    $esatti[$nome] = $id;
                else {
                    $parziali[$nome] = self::unicoCompatibile(explode('-', $id), $parole);
                    // the same person may be written differently on two sites
                    $elencati[$parziali[$nome]][$id] = true;
                }
            }
        }

        $reclamati = array_count_values(array_filter($esatti));

        foreach ($parziali as $nome => $id) {
            if ($id !== null && (isset($reclamati[$id]) || count($elencati[$id]) > 1))
                $parziali[$nome] = null;
        }

        return $esatti + $parziali;
    }

    /**
     * Il docente il cui nome contiene tutte le parole del nome elencato, o viceversa
     * (secondi nomi presenti solo da una parte), purché sia l'unico e le parole in
     * comune siano almeno due.
     *
     * @param  array $elencato  parole del nome sul sito
     * @param  array $parole    id => parole del nome di ogni docente
     * @return string|null
     */
    private static function unicoCompatibile(array $elencato, array $parole): ?string
    {
        $trovato = null;

        // particles like "di" or "la" don't tell people apart
        $particelle = ['d', 'da', 'de', 'del', 'della', 'di', 'la', 'le', 'li', 'lo'];

        foreach ($parole as $id => $docente) {
            $comuni = count(array_intersect($elencato, $docente));
            $significative = count(array_diff(array_intersect($elencato, $docente), $particelle));
            if ($significative < 2)
                continue;
            if ($comuni < 2 || ($comuni !== count($elencato) && $comuni !== count($docente)))
                continue;

            if ($trovato !== null)
                return null;

            $trovato = $id;
        }

        return $trovato;
    }

    /**
     * Profili elencati nelle pagine dei docenti del sito: url => nome.
     *
     * @param  array $sito
     * @return array
     */
    private function profili(array $sito): array
    {
        $profili = [];

        foreach ($sito['elenchi'] as $elenco) {
            $xpath = $this->pagina($sito['base'] . $elenco);
            if ($xpath === null)
                continue;

            foreach ($xpath->query(config('docenti.foto.elenco')) as $link) {
                $nome = trim(preg_replace('/\s+/u', ' ', $link->textContent));

                if ($nome !== '')
                    $profili[$this->assoluto($sito['base'], $link->getAttribute('href'))] = $nome;
            }
        }

        return $profili;
    }

    /**
     * Indirizzo assoluto della foto nel profilo, o null se il docente non ne ha una.
     *
     * @param  DOMXPath $xpath  pagina del profilo
     * @param  string   $profilo
     * @return string|null
     */
    private function foto(DOMXPath $xpath, string $profilo): ?string
    {
        $img = $xpath->query(config('docenti.foto.foto'))->item(0);
        $src = $img === null ? '' : trim($img->getAttribute('src'));

        // some profiles inline the image as a data: URI, too big to store and not a link
        if ($src === '' || !preg_match('#^(https?://|/)#', $src))
            return null;

        return $this->assoluto($profilo, $src);
    }

    /**
     * Scarica una pagina, una richiesta alla volta e con una pausa per non
     * pesare sui siti dei dipartimenti.
     *
     * @param  string $url
     * @return DOMXPath|null
     */
    private function pagina(string $url): ?DOMXPath
    {
        usleep(config('docenti.foto.pausa_ms') * 1000);

        try {
            $response = Http::withHeaders(['User-Agent' => config('docenti.foto.user_agent')])
                ->timeout(20)
                ->get($url);
        } catch (\Exception $e) {
            $this->warn("$url: {$e->getMessage()}");
            return null;
        }

        if (!$response->successful()) {
            $this->warn("$url: HTTP {$response->status()}");
            return null;
        }

        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $response->body());
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    /**
     * Risolve un indirizzo relativo alla radice del sito (i siti usano solo
     * indirizzi assoluti o che iniziano con /).
     *
     * @param  string $pagina
     * @param  string $url
     * @return string
     */
    private function assoluto(string $pagina, string $url): string
    {
        if (preg_match('#^https?://#', $url))
            return $url;

        $parti = parse_url($pagina);
        return $parti['scheme'] . '://' . $parti['host'] . '/' . ltrim($url, '/');
    }
}
