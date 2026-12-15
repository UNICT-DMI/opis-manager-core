<?php

namespace App\Console\Commands;

use DOMXPath;
use DOMDocument;
use App\Models\DocenteFoto;
use App\Models\Insegnamento;
use App\Support\DocenteName;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use App\Http\Controllers\DocenteController;

class ImportDocentiFoto extends Command
{
    /**
     * Al posto del codice della persona, quando due persone con lo stesso nome
     * insegnano entrambe nei corsi del docente.
     *
     * @var string
     */
    private const OMONIMI = '';

    /**
     * Se finora sono state lette tutte le pagine richieste, di tutti i siti: altrimenti
     * un omonimo può passare inosservato.
     *
     * @var bool
     */
    private $completo;

    /**
     * Docenti che hanno già una foto, da non cercare negli altri siti: id => true.
     *
     * @var array
     */
    private $visti;

    /**
     * Profili del personale che sono sicuramente del docente: host => [id => true].
     *
     * @var array
     */
    private $cercati;

    /**
     * Foto del personale in pagine che non dicono di chi sono: id => [nome, foto, url, host].
     *
     * @var array
     */
    private $incerte;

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

        $this->completo = !$soloSiti;
        $this->cercati = [];
        $this->incerte = [];
        $this->visti = $this->option('solo-mancanti')
            ? array_fill_keys(DocenteFoto::pluck('docente')->all(), true)
            : [];

        $siti = [];
        $basi = [];
        foreach (config('docenti.foto.siti') as $sito) {
            $host = parse_url($sito['base'], PHP_URL_HOST);
            if (!$soloSiti || in_array($host, $soloSiti, true)) {
                $siti[$host] = $this->profili($sito);
                $basi[$host] = $sito['base'];
            }
        }

        $ids = $this->risolviNomi($siti, $docenti, $parole);
        $docentiCorsi = $this->profiliDaiCorsi($basi);

        foreach ($siti as $host => $profili)
            $this->importaPersonale($host, $profili, $ids, $docentiCorsi);

        $this->importaCorsi($docentiCorsi);

        return 0;
    }

    /**
     * Importa le foto dei docenti nell'elenco del personale di un sito.
     *
     * @param  string $host
     * @param  array  $profili       url => nome
     * @param  array  $ids           nome => id|null
     * @param  array  $docentiCorsi  vedi profiliDaiCorsi()
     * @return void
     */
    private function importaPersonale(string $host, array $profili, array $ids, array $docentiCorsi): void
    {
        $trovate = 0;
        $conosciuti = 0;

        foreach ($profili as $url => $nome) {
            $id = $ids[$nome];

            // only teachers in the OPIS data are worth a request, and none once a photo
            // is found: many are listed by more than one department
            if ($id === null || isset($this->visti[$id]))
                continue;

            $conosciuti++;
            $persona = $docentiCorsi[$id]['persona'] ?? null;

            // two people with this name teach the courses: the list does not say which one this is
            if ($persona === self::OMONIMI)
                continue;

            if ($this->importaProfilo($id, $nome, $url, $host, $persona))
                $trovate++;
        }

        $this->info(sprintf(
            '%s: %d profili, %d docenti presenti nei dati OPIS, %d con foto',
            $host, count($profili), $conosciuti, $trovate
        ));
    }

    /**
     * Importa la foto di un profilo dell'elenco del personale.
     *
     * @param  string $id
     * @param  string $nome
     * @param  string $url   indirizzo del profilo
     * @param  string $host
     * @param  string|null $persona  codice della persona trovato nei corsi di studio
     * @return bool   true se la foto del profilo è quella salvata
     */
    private function importaProfilo(string $id, string $nome, string $url, string $host, ?string $persona): bool
    {
        $xpath = $this->pagina($url);

        // a failed request says nothing about the photo: keep what is stored
        if ($xpath === null)
            return false;

        $codice = $this->persona($xpath);
        $verificato = $persona !== null && $codice === $persona;
        $foto = $verificato || $persona === null || $codice === null ? $this->foto($xpath, $url) : null;

        if ($verificato)
            $this->cercati[$host][$id] = true;

        // the page does not say whose it is: the profile found through the courses comes first
        if ($persona !== null && $codice === null && $foto !== null) {
            $this->incerte += [$id => [$nome, $foto, $url, $host]];
            return false;
        }

        return $this->salvaFoto($id, $nome, $foto, $url, $host, $verificato);
    }

    /**
     * Importa le foto dei docenti trovati nei corsi di studio e non ancora in quelle
     * del personale, ed elimina quelle degli omonimi.
     *
     * @param  array $docentiCorsi  vedi profiliDaiCorsi()
     * @return void
     */
    private function importaCorsi(array $docentiCorsi): void
    {
        $trovate = 0;

        foreach ($docentiCorsi as $id => $docente) {
            if ($docente['persona'] === self::OMONIMI)
                DocenteFoto::where('docente', $id)->delete();
            elseif (!isset($this->visti[$id]) && $this->importaDocente($id, $docente['profili']))
                $trovate++;
        }

        $this->info(sprintf('corsi di studio: %d docenti presenti nei dati OPIS, %d altri con foto', count($docentiCorsi), $trovate));
    }

    /**
     * Importa la foto di un docente dai profili trovati nei corsi di studio o, se non
     * ne hanno, dal profilo del personale che non dice di chi è.
     *
     * @param  string $id
     * @param  array  $profili  host => [url, nome]
     * @return bool   true se la foto di un profilo è quella salvata
     */
    private function importaDocente(string $id, array $profili): bool
    {
        foreach ($profili as $host => [$url, $nome]) {
            // the staff list of this site already led to the same profile, without a photo
            if (isset($this->cercati[$host][$id])) {
                $this->salvaFoto($id, $nome, null, $url, $host, true);
                continue;
            }

            $xpath = $this->pagina($url);

            if ($xpath !== null && $this->salvaFoto($id, $nome, $this->foto($xpath, $url), $url, $host, true))
                return true;
        }

        if (!isset($this->incerte[$id]))
            return false;

        [$nome, $foto, $url, $host] = $this->incerte[$id];

        return $this->salvaFoto($id, $nome, $foto, $url, $host, false);
    }

    /**
     * Salva la foto del profilo, o elimina quella salvata se il profilo non ne ha più una.
     * Un docente senza foto qui può averne una in un altro sito, quindi non è tra i visti.
     *
     * @param  string $id
     * @param  string $nome
     * @param  string|null $foto
     * @param  string $url   indirizzo del profilo
     * @param  string $host
     * @param  bool   $verificato  se il profilo è sicuramente del docente, e non solo per il nome
     * @return bool   true se la foto del profilo è quella salvata
     */
    private function salvaFoto(string $id, string $nome, ?string $foto, string $url, string $host, bool $verificato): bool
    {
        if ($foto === null) {
            DocenteFoto::where('docente', $id)->where('profilo_url', $url)->delete();
            return false;
        }

        // with some pages missing the stored photo may be surer than this one
        if (!$verificato && !$this->completo
            && DocenteFoto::where('docente', $id)->where('profilo_url', '!=', $url)->exists())
            return false;

        DocenteFoto::updateOrCreate(['docente' => $id], [
            'nome'          => $nome,
            'foto_url'      => $foto,
            'profilo_url'   => $url,
            'sito'          => $host,
        ]);
        $this->visti[$id] = true;

        return true;
    }

    /**
     * Codice della persona a cui appartiene il profilo, o null se la pagina non lo
     * riporta: è quello usato per caricare le pubblicazioni, uguale in tutti i siti.
     *
     * @param  DOMXPath $xpath  pagina del profilo
     * @return string|null
     */
    private function persona(DOMXPath $xpath): ?string
    {
        $script = $xpath->evaluate("string(//script[contains(., 'cf=')])");

        return preg_match('/[?&]cf=([^&\'"]+)/', $script, $parti) ? rawurldecode($parti[1]) : null;
    }

    /**
     * Codici degli insegnamenti di ogni docente: id => [codice_gomp => true].
     *
     * @return array
     */
    private function codiciInsegnamenti(): array
    {
        $codici = [];

        foreach (Insegnamento::whereNotNull('docente')->distinct()->get(['docente', 'codice_gomp']) as $insegnamento) {
            $key = DocenteName::key($insegnamento->docente);
            if ($key !== null)
                $codici[DocenteName::slug($key)][$insegnamento->codice_gomp] = true;
        }

        return $codici;
    }

    /**
     * Docenti elencati nelle pagine dei corsi di studio dei siti: gli elenchi del
     * personale ne omettono alcuni che hanno comunque un profilo.
     *
     * Il nome da solo non distingue gli omonimi, quindi il docente deve avere nei dati
     * OPIS anche un insegnamento elencato accanto al suo nome. Se due persone diverse
     * soddisfano entrambe le condizioni non si prende nessuna delle due.
     * Chi è verificato in un sito lo è in tutti, perché il codice della persona è lo stesso.
     *
     * @param  array $basi  host => indirizzo del sito
     * @return array id => ['persona' => codice della persona o OMONIMI, 'profili' => [host => [url, nome]]]
     */
    private function profiliDaiCorsi(array $basi): array
    {
        $codici = $this->codiciInsegnamenti();
        $docenti = [];
        $verificati = [];

        foreach ($basi as $host => $base) {
            foreach ($this->corsi($base) as $corso) {
                $xpath = $this->pagina("$base/corsi/$corso/docenti");
                if ($xpath === null)
                    continue;

                foreach ($xpath->query(config('docenti.foto.elenco_corso')) as $link) {
                    $nome = trim(preg_replace('/\s+/u', ' ', $link->textContent));
                    $key = DocenteName::key($nome);
                    $id = $key === null ? null : DocenteName::slug($key);

                    // "uid.<...>" identifies the person: it is the same in every course and on every site
                    if ($id === null || !preg_match('#/uid\.([^/?]+)#', $link->getAttribute('href'), $uid))
                        continue;

                    $persona = rawurldecode($uid[1]);
                    $docenti[$id][$persona][$host] = ["$base/docenti/uid.{$uid[1]}", $nome];

                    foreach ($xpath->query('ancestor::tr[1]//text()', $link) as $testo) {
                        if (preg_match('/^\s*(\d+) - /', $testo->nodeValue, $codice) && isset($codici[$id][$codice[1]]))
                            $verificati[$id][$persona] = true;
                    }
                }
            }
        }

        foreach ($verificati as $id => $persone) {
            $persona = (string) key($persone);
            $verificati[$id] = count($persone) === 1
                ? ['persona' => $persona, 'profili' => $docenti[$id][$persona]]
                : ['persona' => self::OMONIMI, 'profili' => []];
        }

        return $verificati;
    }

    /**
     * Corsi di studio a cui rimanda la pagina iniziale del sito (es. "l-31").
     *
     * @param  string $base
     * @return array
     */
    private function corsi(string $base): array
    {
        $xpath = $this->pagina("$base/");
        $corsi = [];

        if ($xpath === null)
            return $corsi;

        foreach ($xpath->query("//a[contains(@href, 'corsi/')]") as $link) {
            $url = $this->assoluto($base, $link->getAttribute('href'));

            if (preg_match('#^' . preg_quote($base, '#') . '/(?:it/)?corsi/([^/?\#]+)#', $url, $parti))
                $corsi += [strtolower($parti[1]) => $parti[1]];
        }

        return $corsi;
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
                ->withOptions(['verify' => config('docenti.foto.certificati')[parse_url($url, PHP_URL_HOST)] ?? true])
                ->timeout(20)
                ->get($url);
        } catch (\Exception $e) {
            $this->warn("$url: {$e->getMessage()}");
            $this->completo = false;
            return null;
        }

        if (!$response->successful()) {
            $this->warn("$url: HTTP {$response->status()}");
            $this->completo = false;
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
