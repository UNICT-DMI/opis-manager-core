<?php

namespace Tests\Unit\Support;

use Tests\TestCase;
use App\Support\DocenteName;

class DocenteNameTest extends TestCase
{
    /** @test */
    public function same_key_regardless_of_case_order_and_spaces(): void
    {
        $this->assertEquals('allegra dario', DocenteName::key('ALLEGRA DARIO'));
        $this->assertEquals('allegra dario', DocenteName::key('Dario ALLEGRA'));
        $this->assertEquals('allegra dario', DocenteName::key(' DARIO  ALLEGRA '));
        $this->assertEquals('allegra stefania', DocenteName::key('ALLEGRA STEFANIA'));
    }

    /** @test */
    public function removes_accents_and_apostrophes(): void
    {
        $this->assertEquals('dario zappala', DocenteName::key("ZAPPALA' DARIO"));
        $this->assertEquals('dario zappala', DocenteName::key('Dario ZAPPALÀ'));
    }

    /** @test */
    public function placeholders_and_empty_values_have_no_key(): void
    {
        $this->assertNull(DocenteName::key(null));
        $this->assertNull(DocenteName::key('   '));
        $this->assertNull(DocenteName::key('-- manca ! --'));
        $this->assertNull(DocenteName::key('non assegnato'));
        $this->assertNull(DocenteName::key('Test Docente di'));
    }

    /** @test */
    public function applies_aliases(): void
    {
        $this->assertEquals('chirinos karin', DocenteName::key('CHIIRINOS KARIN'));
        $this->assertEquals('calvi ilia valeria', DocenteName::key('CALVI VALERIA'));
    }

    /** @test */
    public function slug_joins_tokens_with_dashes(): void
    {
        $this->assertEquals('allegra-dario', DocenteName::slug('allegra dario'));
    }

    /** @test */
    public function display_name_uses_surname_from_mixed_case_variant(): void
    {
        $nome = DocenteName::displayName([
            'DARIO ALLEGRA'     => ['2020/2021'],
            'Dario ALLEGRA'     => ['2019/2020'],
        ]);

        $this->assertEquals('Allegra Dario', $nome);
    }

    /** @test */
    public function display_name_skips_years_with_ambiguous_order(): void
    {
        $nome = DocenteName::displayName([
            'DARIO ALLEGRA'     => ['2019/2020', '2020/2021'],
            'ALLEGRA DARIO'     => ['2018/2019'],
        ]);

        $this->assertEquals('Allegra Dario', $nome);
    }

    /** @test */
    public function display_name_prefers_most_recent_variant(): void
    {
        $nome = DocenteName::displayName([
            'LO FARO MARIA JOSE\' IRENE'    => ['2024/2025'],
            'MARIA JOSE\' IRENE LO FARO'    => ['2020/2021'],
        ]);

        $this->assertEquals('Lo Faro Maria Jose\' Irene', $nome);
    }

    /** @test */
    public function display_name_ignores_spellings_fixed_by_an_alias(): void
    {
        $nome = DocenteName::displayName([
            'MARRANZANO MARINA'     => ['2017/2018', '2024/2025'],
            'Maria MARRANZANO'      => ['2019/2020'],
        ]);

        $this->assertEquals('Marranzano Marina', $nome);
    }

    /** @test */
    public function display_name_prefers_reliable_years_over_mixed_case(): void
    {
        $nome = DocenteName::displayName([
            'SPATOLA CORRADO'       => ['2018/2019', '2024/2025'],
            'Spatola CORRADO'       => ['2019/2020'],
        ]);

        $this->assertEquals('Spatola Corrado', $nome);
    }

    /** @test */
    public function capitalizes_the_letter_after_an_apostrophe(): void
    {
        $this->assertEquals('D\'Agata Antonio', DocenteName::displayName(['D\'AGATA ANTONIO' => ['2024/2025']]));
        $this->assertEquals('Dell\'Osso Riccardo', DocenteName::displayName(['DELL\'OSSO RICCARDO' => ['2024/2025']]));
    }
}
