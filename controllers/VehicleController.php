<?php

require_once __DIR__ . '/../models/Vehicle.php';
require_once __DIR__ . '/_helpers.php';
class VehicleController
{
    private Vehicle $vehicleModel;
    private int $driverId;

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $this->driverId = $this->requireDriver();
        $this->vehicleModel = new Vehicle();

        if (
            !isset($_SESSION['vehicle_csrf_token']) ||
            !is_string($_SESSION['vehicle_csrf_token'])
        ) {
            $_SESSION['vehicle_csrf_token'] = bin2hex(
                random_bytes(32)
            );
        }
    }

    /**
     * Vérifier que l'utilisateur est un conducteur connecté.
     *
     * Convention de session à partager avec le pôle 3 :
     * $_SESSION['user_id'] : identifiant dans users.id
     * $_SESSION['role']    : driver, passenger ou admin
     */
    private function requireDriver(): int
    {
        $userId = $_SESSION['user_id'] ?? null;
        $role = $_SESSION['role'] ?? null;

        if (!is_int($userId) && !is_string($userId)) {
            $this->abort(
                401,
                'Vous devez vous connecter pour accéder à cet espace.'
            );
        }

        $validatedId = filter_var(
            $userId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($validatedId === false) {
            $this->abort(
                401,
                'Votre session est invalide. Reconnectez-vous.'
            );
        }

        if ($role !== 'driver') {
            $this->abort(
                403,
                'Cet espace est réservé aux conducteurs.'
            );
        }

        return $validatedId;
    }

    /**
     * Point d'entrée du contrôleur.
     *
     * GET  : afficher les véhicules ou le formulaire de modification.
     * POST : ajouter, modifier ou supprimer un véhicule.
     */
    public function handleRequest(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $this->index();
            return;
        }

        if ($method !== 'POST') {
            header('Allow: GET, POST');
            $this->abort(405, 'Méthode HTTP non autorisée.');
        }

        $this->verifyCsrfToken();

        $action = $_POST['action'] ?? '';

        if (
            !is_string($action) ||
            !in_array($action, ['create', 'update', 'delete'], true)
        ) {
            $this->abort(400, 'Action invalide.');
        }

        $vehicleId = null;

        // Conserver les saisies en cas d'erreur du formulaire.
        $formData = $action === 'delete'
            ? []
            : $this->collectFormData();

        try {
            if ($action === 'update' || $action === 'delete') {
                $vehicleId = $this->positiveInteger(
                    $_POST['vehicle_id'] ?? null,
                    'Identifiant du véhicule invalide.'
                );
            }

            switch ($action) {
                case 'create':
                    $this->store($formData);
                    $message = 'Le véhicule a été ajouté.';
                    break;

                case 'update':
                    $this->update($vehicleId, $formData);
                    $message = 'Le véhicule a été modifié.';
                    break;

                case 'delete':
                    $this->destroy($vehicleId);
                    $message = 'Le véhicule a été supprimé.';
                    break;
            }

            unset($_SESSION['vehicle_old_input']);

            $this->setFlash('success', $message);
            $this->redirectToIndex();
        } catch (PDOException $e) {
            // Journaliser les détails techniques côté serveur.
            error_log(
                'VehicleController : ' . $e->getMessage()
            );

            $mysqlErrorCode = (int) ($e->errorInfo[1] ?? 0);

            if ($mysqlErrorCode === 1062) {
                $message = 'Cette immatriculation est déjà enregistrée.';
            } else {
                $message = 'L’opération a échoué. Veuillez réessayer.';
            }
        } catch (InvalidArgumentException $e) {
            $message = $e->getMessage();
        } catch (RuntimeException $e) {
            // Messages métier produits par le modèle.
            $message = $e->getMessage();
        } catch (Throwable $e) {
            error_log(
                'VehicleController : ' . $e->getMessage()
            );

            $message = 'Une erreur inattendue est survenue.';
        }

        if ($action !== 'delete') {
            $_SESSION['vehicle_old_input'] = [
                'action' => $action,
                'vehicle_id' => $vehicleId,
                'data' => $formData
            ];
        } else {
            unset($_SESSION['vehicle_old_input']);
        }

        $this->setFlash('error', $message);

        $editId = $action === 'update' ? $vehicleId : null;
        $this->redirectToIndex($editId);
    }

    /**
     * Préparer les données et afficher la vue.
     */
    private function index(): void
    {
        $vehicleToEdit = null;

        try {
            if (isset($_GET['edit_id'])) {
                $editId = $this->positiveInteger(
                    $_GET['edit_id'],
                    'Identifiant du véhicule invalide.'
                );

                $vehicleToEdit = $this->vehicleModel->getById(
                    $editId,
                    $this->driverId
                );

                if ($vehicleToEdit === null) {
                    $this->abort(
                        404,
                        'Véhicule introuvable ou non autorisé.'
                    );
                }
            }

            $vehicles = $this->vehicleModel->getByDriver(
                $this->driverId
            );
        } catch (InvalidArgumentException $e) {
            $this->abort(400, $e->getMessage());
        } catch (Throwable $e) {
            error_log(
                'VehicleController index : ' . $e->getMessage()
            );

            $this->abort(
                500,
                'Impossible de charger les véhicules.'
            );
        }

        // Variables accessibles dans views/driver/vehicles.php.
        $csrfToken = $_SESSION['vehicle_csrf_token'];

        $flash = $_SESSION['vehicle_flash'] ?? null;
        unset($_SESSION['vehicle_flash']);

        $oldInput = [];

        $savedInput = $_SESSION['vehicle_old_input'] ?? null;
        unset($_SESSION['vehicle_old_input']);

        if (is_array($savedInput)) {
            $isCreateForm = (
                $vehicleToEdit === null &&
                ($savedInput['action'] ?? '') === 'create'
            );

            $isMatchingEditForm = (
                $vehicleToEdit !== null &&
                ($savedInput['action'] ?? '') === 'update' &&
                (int) ($savedInput['vehicle_id'] ?? 0)
                    === (int) $vehicleToEdit['id']
            );

            if ($isCreateForm || $isMatchingEditForm) {
                $oldInput = $savedInput['data'] ?? [];
            }
        }

        require __DIR__ . '/../views/driver/vehicles.php';
    }

    /**
     * Ajouter un véhicule au conducteur connecté.
     */
    private function store(array $data): void
    {
        $places = $this->positiveInteger(
            $data['places_disponibles'],
            'Le nombre de places doit être un entier positif.'
        );

        $this->vehicleModel->create(
            $this->driverId,
            $data['type_vehicule'],
            $data['marque'],
            $data['modele'],
            $data['couleur'],
            $data['immatriculation'],
            $places,
            $data['casque_fourni'] === '1'
        );
    }

    /**
     * Modifier un véhicule du conducteur connecté.
     */
    private function update(int $vehicleId, array $data): void
    {
        $places = $this->positiveInteger(
            $data['places_disponibles'],
            'Le nombre de places doit être un entier positif.'
        );

        $this->vehicleModel->update(
            $vehicleId,
            $this->driverId,
            $data['type_vehicule'],
            $data['marque'],
            $data['modele'],
            $data['couleur'],
            $data['immatriculation'],
            $places,
            $data['casque_fourni'] === '1'
        );
    }

    /**
     * Supprimer un véhicule du conducteur connecté.
     */
    private function destroy(int $vehicleId): void
    {
        $this->vehicleModel->delete(
            $vehicleId,
            $this->driverId
        );
    }

    /**
     * Lire uniquement les champs attendus du formulaire.
     * L'identifiant du conducteur ne vient jamais du formulaire.
     */
    private function collectFormData(): array
    {
        return [
            'type_vehicule' => $this->postString('type_vehicule'),
            'marque' => $this->postString('marque'),
            'modele' => $this->postString('modele'),
            'couleur' => $this->postString('couleur'),
            'immatriculation' => $this->postString('immatriculation'),
            'places_disponibles' => $this->postString(
                'places_disponibles'
            ),
            'casque_fourni' => $this->postString('casque_fourni')
        ];
    }

    /**
     * Lire un champ texte sans accepter de tableau.
     */
    private function postString(string $name): string
    {
        $value = $_POST[$name] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    /**
     * Valider un entier strictement positif.
     */
    private function positiveInteger(
        mixed $value,
        string $message
    ): int {
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException($message);
        }

        $result = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($result === false) {
            throw new InvalidArgumentException($message);
        }

        return $result;
    }

    /**
     * Vérifier que le formulaire possède le jeton de session.
     */
    private function verifyCsrfToken(): void
    {
        $submittedToken = $_POST['csrf_token'] ?? '';

        if (
            !is_string($submittedToken) ||
            !hash_equals(
                $_SESSION['vehicle_csrf_token'],
                $submittedToken
            )
        ) {
            $this->abort(
                403,
                'Formulaire expiré ou invalide. Rechargez la page.'
            );
        }
    }

    /**
     * Conserver un message jusqu'au prochain affichage.
     */
    private function setFlash(string $type, string $message): void
    {
        $_SESSION['vehicle_flash'] = [
            'type' => $type,
            'message' => $message
        ];
    }

    /**
     * Rediriger après un POST pour éviter un nouvel envoi
     * du formulaire lors de l'actualisation du navigateur.
     */
    private function redirectToIndex(?int $editId = null): void
    {
        $url = 'VehicleController.php';

        if ($editId !== null) {
            $url .= '?edit_id=' . $editId;
        }

        header('Location: ' . $url, true, 303);
        exit;
    }

    /**
     * Arrêter la requête avec un message en texte brut.
     */
    private function abort(int $status, string $message): void
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');

        echo $message;
        exit;
    }
}

/**
 * Exécuter le contrôleur lorsqu'il est appelé directement.
 * Un simple require_once depuis un autre fichier ne le lance pas.
 */
if (
    realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__
) {
    try {
        $controller = new VehicleController();
        $controller->handleRequest();
    } catch (Throwable $e) {
        error_log(
            'Initialisation VehicleController : ' . $e->getMessage()
        );

        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');

        echo 'Impossible de charger l’espace véhicules.';
    }
}