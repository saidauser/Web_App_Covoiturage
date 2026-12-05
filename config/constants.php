<?php
/**
 * Constantes Globales du Projet
 */

// Rôles utilisateurs
define('ROLE_ADMIN', 'admin');
define('ROLE_DRIVER', 'driver');
define('ROLE_PASSENGER', 'passenger');

// Types de véhicules
define('VEHICLE_CAR', 'voiture');
define('VEHICLE_MOTO', 'moto');

// Statuts des trajets (Rides)
define('RIDE_ACTIVE', 'actif');
define('RIDE_FULL', 'complet');
define('RIDE_FINISHED', 'termine');
define('RIDE_CANCELLED', 'annule');

// Statuts des offres InDrive (Ride Offers)
define('OFFER_PROPOSED', 'proposee');
define('OFFER_COUNTER', 'contre_offre');
define('OFFER_ACCEPTED', 'acceptee');
define('OFFER_REFUSED', 'refusee');

// Statuts des réservations (Bookings)
define('BOOKING_PENDING', 'en_attente');
define('BOOKING_CONFIRMED', 'confirmee');
define('BOOKING_REFUSED', 'refusee');
define('BOOKING_CANCELLED', 'annulee');
define('BOOKING_FINISHED', 'terminee');

// Statuts des paiements (Payments)
define('PAYMENT_BLOCKED', 'bloque');
define('PAYMENT_RELEASED', 'verse_au_conducteur');
define('PAYMENT_REFUNDED', 'rembourse');