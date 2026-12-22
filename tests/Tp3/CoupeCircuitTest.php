<?php

declare(strict_types=1);

namespace Tests\Tp3;

use App\Infrastructure\Llm\CoupeCircuit;
use Tests\TestCase;

class CoupeCircuitTest extends TestCase
{
    private function ouvrir(CoupeCircuit $circuit): void
    {
        $circuit->echec();
        $circuit->echec();
        $circuit->echec();
    }

    public function test_il_s_ouvre_au_troisieme_echec(): void
    {
        $circuit = new CoupeCircuit('test', 3, 30);

        $circuit->echec();
        $circuit->echec();
        $this->assertTrue($circuit->autorise());

        $circuit->echec();
        $this->assertFalse($circuit->autorise());
    }

    public function test_apres_la_pause_un_seul_appel_d_essai_passe(): void
    {
        $circuit = new CoupeCircuit('test', 3, 1);
        $this->ouvrir($circuit);

        sleep(2);

        $this->assertTrue($circuit->autorise());
        $this->assertFalse($circuit->autorise());
    }

    public function test_un_essai_reussi_le_referme(): void
    {
        $circuit = new CoupeCircuit('test', 3, 1);
        $this->ouvrir($circuit);
        sleep(2);
        $circuit->autorise();

        $circuit->succes();

        $this->assertTrue($circuit->autorise());
        $this->assertTrue($circuit->autorise());
    }

    public function test_un_essai_rate_le_rouvre(): void
    {
        $circuit = new CoupeCircuit('test', 3, 1);
        $this->ouvrir($circuit);
        sleep(2);
        $circuit->autorise();

        $circuit->echec();

        $this->assertFalse($circuit->autorise());
    }
}
