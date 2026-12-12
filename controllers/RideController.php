<?php
declare(strict_types=1);

require_once __DIR__ . '/../views/driver/_init.php';
require_once __DIR__ . '/../models/Ride.php';
require_once __DIR__ . '/../models/Offer.php';

class RideController
{
    private Ride $rideModel;
    private int $driverId;
    private string $base;

    public function __construct(int $driverId, string $base)
    {
        $this->driverId = $driverId;
        $this->base = $base;
        $this->rideModel = new Ride();
    }

    public function handleRequest(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->handlePost();
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            header('Allow: GET, POST');
            http_response_code(405);
            exit('Méthode HTTP non autorisée.');
        }

        try {
            if (($_GET['page'] ?? '') === 'requests') {
                $this->showRequests();
                return;
            }

            $this->showForm();
        } catch (InvalidArgumentException $exception) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=utf-8');
            exit($exception->getMessage());
        } catch (PDOException $exception) {
            error_log('RideController lecture : ' . $exception->getMessage());
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Impossible de charger les trajets actuellement.');
        }
    }

    private function handlePost(): void
    {
        if (!driver_csrf_valid($this->postString('csrf_token'))) {
            http_response_code(403);
            exit('Formulaire expiré ou invalide. Recharge la page.');
        }

        $action = $this->postString('action');

        try {
            switch ($action) {
                case 'create':
                    $data = $this->collectRideData();
                    $this->rideModel->publishRide($this->driverId, $data);
                    driver_set_flash('success', 'Le trajet a été publié.');
                    $this->redirect('publish');

                case 'update':
                    $rideId = $this->positiveInteger(
                        $_POST['ride_id'] ?? null,
                        'Identifiant de trajet invalide.'
                    );
                    $data = $this->collectRideData();
                    $this->rideModel->update(
                        $rideId,
                        $this->driverId,
                        $data
                    );
                    driver_set_flash('success', 'Le trajet a été modifié.');
                    $this->redirect('publish');

                case 'cancel':
                    $rideId = $this->positiveInteger(
                        $_POST['ride_id'] ?? null,
                        'Identifiant de trajet invalide.'
                    );
                    $this->rideModel->cancelRide($rideId, $this->driverId);
                    driver_set_flash(
                        'success',
                        'Le trajet a été annulé. Les réservations actives sont annulées et les paiements bloqués remboursés.'
                    );
                    $this->redirect('publish');

                case 'respond':
                    $bookingId = $this->positiveInteger(
                        $_POST['booking_id'] ?? null,
                        'Identifiant de demande invalide.'
                    );
                    $decision = $this->postString('decision');
                    $this->rideModel->respondToRequest(
                        $bookingId,
                        $this->driverId,
                        $decision
                    );
                    driver_set_flash(
                        'success',
                        $decision === 'accept'
                            ? 'La demande a été acceptée.'
                            : 'La demande a été refusée et la place libérée.'
                    );
                    $this->redirect('requests');

                default:
                    throw new InvalidArgumentException('Action inconnue.');
            }
        } catch (InvalidArgumentException | RuntimeException $exception) {
            $this->storeFormError($action, $exception->getMessage());
        } catch (PDOException $exception) {
            error_log('RideController : ' . $exception->getMessage());
            $this->storeFormError(
                $action,
                'Une erreur de base de données empêche cette opération.'
            );
        } catch (Throwable $exception) {
            error_log('RideController : ' . $exception->getMessage());
            $this->storeFormError(
                $action,
                'Une erreur inattendue est survenue. Réessaie plus tard.'
            );
        }
    }

    private function showForm(): void
    {
        $base = $this->base;
        $rideToEdit = null;
        $editId = null;

        if (isset($_GET['ride_id'])) {
            $editId = $this->positiveInteger(
                $_GET['ride_id'],
                'Identifiant de trajet invalide.'
            );
            $rideToEdit = $this->rideModel->getById(
                $editId,
                $this->driverId
            );

            if ($rideToEdit === null) {
                http_response_code(404);
                exit('Trajet introuvable ou non autorisé.');
            }
        }

        $vehicles = $this->rideModel->getVehicles($this->driverId);
        $rides = $this->rideModel->getByDriver($this->driverId);
        $driverVerified = $this->rideModel->isDriverVerified($this->driverId);
        $flash = driver_pull_flash();

        $oldForm = $_SESSION['ride_form_old'] ?? null;
        unset($_SESSION['ride_form_old']);
        $oldInput = [];

        if (is_array($oldForm)) {
            $matchesForm = ($oldForm['action'] ?? '') === (
                $rideToEdit === null ? 'create' : 'update'
            );
            $matchesRide = $rideToEdit === null
                || (int) ($oldForm['ride_id'] ?? 0) === $editId;

            if ($matchesForm && $matchesRide) {
                $oldInput = is_array($oldForm['data'] ?? null)
                    ? $oldForm['data']
                    : [];
                $flash = [
                    'type' => 'danger',
                    'message' => (string) ($oldForm['message'] ?? 'Le trajet n’a pas pu être enregistré.'),
                ];
            }
        }

        $csrf = (string) $_SESSION['csrf_token'];
        require __DIR__ . '/../views/driver/publish-ride.php';
    }

    private function showRequests(): void
    {
        $base = $this->base;
        $rideId = null;
        if (isset($_GET['ride_id'])) {
            $rideId = $this->positiveInteger(
                $_GET['ride_id'],
                'Identifiant de trajet invalide.'
            );
        }

        $rides = $this->rideModel->getByDriver($this->driverId);
        $requests = $this->rideModel->getRequests(
            $this->driverId,
            $rideId
        );
        $offers = (new Offer(Database::getInstance()))->getByDriver(
            $this->driverId,
            $rideId
        );
        $flash = driver_pull_flash();
        $csrf = (string) $_SESSION['csrf_token'];
        require __DIR__ . '/../views/driver/ride-requests.php';
    }

    private function collectRideData(): array
    {
        $departure = $this->postString('ville_depart');
        $arrival = $this->postString('ville_arrivee');
        $vehicleId = $this->positiveInteger(
            $_POST['vehicle_id'] ?? null,
            'Sélectionne un véhicule.'
        );
        $places = $this->positiveInteger(
            $_POST['places'] ?? null,
            'Le nombre de places est invalide.'
        );
        $rawDate = $this->postString('date_depart');
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i',
            $rawDate
        );
        $dateErrors = DateTimeImmutable::getLastErrors();

        if (
            $date === false ||
            ($dateErrors !== false &&
                ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
            $date->format('Y-m-d\TH:i') !== $rawDate ||
            $date <= new DateTimeImmutable()
        ) {
            throw new InvalidArgumentException(
                'Choisis une date et une heure futures valides.'
            );
        }

        if (
            $departure === '' ||
            $arrival === '' ||
            mb_strlen($departure) > 100 ||
            mb_strlen($arrival) > 100
        ) {
            throw new InvalidArgumentException(
                'Les villes de départ et d’arrivée doivent être renseignées et valides.'
            );
        }

        $departureLatitude = $this->coordinate(
            'depart_latitude',
            20,
            37
        );
        $departureLongitude = $this->coordinate(
            'depart_longitude',
            -18,
            0
        );
        $arrivalLatitude = $this->coordinate(
            'arrivee_latitude',
            20,
            37
        );
        $arrivalLongitude = $this->coordinate(
            'arrivee_longitude',
            -18,
            0
        );

        if (
            abs($departureLatitude - $arrivalLatitude) < 0.000001 &&
            abs($departureLongitude - $arrivalLongitude) < 0.000001
        ) {
            throw new InvalidArgumentException(
                'Les points de départ et d’arrivée doivent être différents.'
            );
        }

        $rawDistance = $this->postString('distance_km');
        if (!is_numeric($rawDistance)) {
            throw new InvalidArgumentException(
                'Calcule l’itinéraire sur la carte avant de publier le trajet.'
            );
        }
        $distance = (float) $rawDistance;

        if (!is_finite($distance) || $distance <= 0 || $distance > 5000) {
            throw new InvalidArgumentException(
                'La distance calculée est invalide.'
            );
        }

        $rawPrice = str_replace(',', '.', $this->postString('prix_de_base'));
        if (!is_numeric($rawPrice)) {
            throw new InvalidArgumentException('Le prix de base est invalide.');
        }
        $price = (float) $rawPrice;
        if (!is_finite($price) || $price <= 0 || $price > 100000) {
            throw new InvalidArgumentException(
                'Le prix doit être supérieur à 0 et inférieur ou égal à 100 000 DH.'
            );
        }

        $bagage = $this->postString('taille_bagage');
        if (!in_array($bagage, ['aucun', 'petit', 'moyen', 'grand'], true)) {
            throw new InvalidArgumentException('Taille de bagage invalide.');
        }

        return [
            'vehicle_id' => $vehicleId,
            'ville_depart' => $departure,
            'ville_arrivee' => $arrival,
            'depart_latitude' => $departureLatitude,
            'depart_longitude' => $departureLongitude,
            'arrivee_latitude' => $arrivalLatitude,
            'arrivee_longitude' => $arrivalLongitude,
            'date_depart' => $date->format('Y-m-d H:i:s'),
            'distance_km' => round($distance, 2),
            'prix_de_base' => round($price, 2),
            'places' => $places,
            'pref_fumeur' => $this->postCheckbox('pref_fumeur'),
            'pref_animaux' => $this->postCheckbox('pref_animaux'),
            'pref_musique' => $this->postCheckbox('pref_musique'),
            'pref_femmes_uniquement' => $this->postCheckbox('pref_femmes_uniquement'),
            'taille_bagage' => $bagage,
        ];
    }

    private function postCheckbox(string $name): int
    {
        $value = $_POST[$name] ?? '';

        if (!is_string($value) || !in_array($value, ['1', 'on'], true)) {
            return 0;
        }

        return 1;
    }

    private function postString(string $name): string
    {
        $value = $_POST[$name] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    private function coordinate(string $name, float $minimum, float $maximum): float
    {
        $raw = $this->postString($name);

        if (!is_numeric($raw)) {
            throw new InvalidArgumentException(
                'Choisis les points de départ et d’arrivée sur la carte.'
            );
        }

        $coordinate = (float) $raw;

        if (
            !is_finite($coordinate) ||
            $coordinate < $minimum ||
            $coordinate > $maximum
        ) {
            throw new InvalidArgumentException(
                'Les coordonnées sélectionnées ne sont pas valides pour le Maroc.'
            );
        }

        return round($coordinate, 7);
    }

    private function positiveInteger(mixed $value, string $message): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException($message);
        }

        $integer = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($integer === false) {
            throw new InvalidArgumentException($message);
        }

        return $integer;
    }

    private function storeFormError(string $action, string $message): void
    {
        if (in_array($action, ['create', 'update'], true)) {
            $_SESSION['ride_form_old'] = [
                'action' => $action,
                'ride_id' => filter_var(
                    $_POST['ride_id'] ?? null,
                    FILTER_VALIDATE_INT
                ) ?: 0,
                'data' => $_POST,
                'message' => $message,
            ];
            $this->redirect(
                'publish',
                $action === 'update'
                    ? (int) ($_POST['ride_id'] ?? 0)
                    : null
            );
        }

        driver_set_flash('danger', $message);
        $this->redirect('requests');
    }

    private function redirect(string $page, ?int $rideId = null): void
    {
        $url = $this->base . '/controllers/RideController.php';

        if ($page === 'requests') {
            $url .= '?page=requests';
        } elseif ($rideId !== null && $rideId > 0) {
            $url .= '?ride_id=' . $rideId;
        }

        header('Location: ' . $url, true, 303);
        exit;
    }
}

if ($driverId < 1) {
    header('Location: ' . $base . '/views/auth/login.php');
    exit;
}

(new RideController($driverId, $base))->handleRequest();
