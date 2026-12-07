<?php

namespace App\Modules\Ideas\Models;

use Illuminate\Database\Eloquent\Model;

class ContentProfile extends Model
{
    protected $fillable = ['business', 'audience', 'region', 'tone', 'offer', 'avoid', 'ideas_per_batch', 'weekly_auto'];

    protected function casts(): array
    {
        return ['weekly_auto' => 'boolean'];
    }

    /** Perfil único do sistema; criado com um texto inicial que o usuário ajusta. */
    public static function current(): self
    {
        return self::first() ?? new self([
            'business' => 'Associação de proteção veicular (não é seguradora): proteção contra roubo, furto, colisão e terceiros, com assistência 24h, reboque e carro reserva.',
            'audience' => 'Donos de carros e motos, de 25 a 55 anos, que acham o seguro tradicional caro ou foram recusados por seguradoras.',
            'region' => '',
            'tone' => 'Próximo, direto e confiável. Linguagem simples, sem juridiquês. Mostrar gente real e situações do dia a dia.',
            'offer' => 'Fazer uma cotação pelo WhatsApp.',
            'avoid' => 'Chamar de "seguro" (é proteção veicular). Prometer cobertura que depende do regulamento. Expor associados sem autorização.',
            'ideas_per_batch' => 5,
            'weekly_auto' => true,
        ]);
    }
}
