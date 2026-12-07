<?php
/**
 * Modèle Payment — table `payments` (séquestre simulé).
 * Statuts : bloque -> verse_au_conducteur | rembourse
 */
class Payment
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public static function generateReference(): string
    {
        return 'TXN-SIMU-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(6)));
    }

    /** Enregistre le paiement avec les fonds bloqués (séquestre). */
    public function createBlocked(int $bookingId, float $montant, string $mode): string
    {
        if (!in_array($mode, ['simulation_carte', 'paypal'], true)) {
            throw new InvalidArgumentException('Mode de paiement invalide.');
        }
        $ref = self::generateReference();
        $stmt = $this->db->prepare(
            "INSERT INTO payments (booking_id, montant, mode_paiement, statut, transaction_ref)
             VALUES (:booking_id, :montant, :mode, 'bloque', :ref)"
        );
        $stmt->execute([
            ':booking_id' => $bookingId,
            ':montant'    => $montant,
            ':mode'       => $mode,
            ':ref'        => $ref,
        ]);
        return $ref;
    }

    public function findByBooking(int $bookingId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM payments WHERE booking_id = :id");
        $stmt->execute([':id' => $bookingId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Débloque les fonds vers le conducteur (après validation du PIN). */
    public function release(int $bookingId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE payments SET statut = 'verse_au_conducteur'
             WHERE booking_id = :id AND statut = 'bloque'"
        );
        $stmt->execute([':id' => $bookingId]);
        return $stmt->rowCount() > 0;
    }

    /** Rembourse le passager (annulation). */
    public function refund(int $bookingId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE payments SET statut = 'rembourse'
             WHERE booking_id = :id AND statut = 'bloque'"
        );
        $stmt->execute([':id' => $bookingId]);
        return $stmt->rowCount() > 0;
    }
}
