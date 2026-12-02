<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ResultatPairRecu implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array{bibliotheque: string, statut: string, adresse: string|null, texte_normalise: string|null, recu_le: string}  $resultat
     */
    public function __construct(
        public readonly string $identifiant,
        public readonly array $resultat,
    ) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new Channel("recherche-reseau.{$this->identifiant}")];
    }

    public function broadcastAs(): string
    {
        return 'resultat';
    }

    /** @return array{identifiant: string, resultat: array<string, mixed>} */
    public function broadcastWith(): array
    {
        return [
            'identifiant' => $this->identifiant,
            'resultat' => $this->resultat,
        ];
    }
}
