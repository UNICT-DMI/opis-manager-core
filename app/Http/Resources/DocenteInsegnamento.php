<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class DocenteInsegnamento extends JsonResource
{
    /**
     * Insegnamento con un riepilogo del corso di studi e del dipartimento,
     * così che la pagina del docente non debba fare altre richieste.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        $cds = $this->corsoDiStudi;
        $dipartimento = $cds !== null ? $cds->dipartimento : null;

        return [
            'id'                => $this->id,
            'codice_gomp'       => $this->codice_gomp,
            'nome'              => $this->nome,
            'anno_accademico'   => $this->anno_accademico,
            'anno'              => $this->anno,
            'semestre'          => $this->semestre,
            'cfu'               => $this->cfu,
            'docente'           => $this->docente,
            'canale'            => $this->canale,
            'id_modulo'         => $this->id_modulo,
            'nome_modulo'       => $this->nome_modulo,
            'ssd'               => $this->ssd,
            'id_cds'            => $this->id_cds,
            'schedeopis'        => $this->schedeOpis === null ? null : (new StructuredSchedeOpis($this->schedeOpis))->resolve(),
            'cds'               => $cds === null ? null : [
                'id'                => $cds->id,
                'unict_id'          => $cds->unict_id,
                'nome'              => $cds->nome,
                'classe'            => $cds->classe,
                'anno_accademico'   => $cds->anno_accademico,
            ],
            'dipartimento'      => $dipartimento === null ? null : [
                'id'                => $dipartimento->id,
                'unict_id'          => $dipartimento->unict_id,
                'nome'              => $dipartimento->nome,
                'anno_accademico'   => $dipartimento->anno_accademico,
            ],
        ];
    }
}
