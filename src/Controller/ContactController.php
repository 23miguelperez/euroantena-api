<?php

namespace App\Controller;

use App\Service\EmpresaNotifier;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

class ContactController extends AbstractController
{
    #[Route('/api/contact', name: 'api_contact', methods: ['POST'])]
    public function contact(
        Request $request,
        EmpresaNotifier $notifier,
        #[Autowire(service: 'limiter.contact')] RateLimiterFactoryInterface $contactLimiter,
    ): JsonResponse {
        $limiter = $contactLimiter->create($request->getClientIp() ?? 'desconocida');
        if (!$limiter->consume()->isAccepted()) {
            return $this->json(['error' => 'Has enviado demasiados mensajes. Inténtalo más tarde.'], 429);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Datos no válidos'], 400);
        }

        // Campo trampa (honeypot): invisible para personas, los bots lo rellenan.
        // Respondemos "ok" sin enviar nada para no darles pistas.
        if (trim((string) ($data['website'] ?? '')) !== '') {
            return $this->json(['message' => 'Mensaje enviado']);
        }

        $nombre = trim((string) ($data['nombre'] ?? ''));
        if ($nombre === '' || mb_strlen($nombre) > 100) {
            return $this->json(['error' => 'El nombre es obligatorio (máximo 100 caracteres)'], 422);
        }

        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 180) {
            return $this->json(['error' => 'El email no es válido'], 422);
        }

        $telefono = trim((string) ($data['telefono'] ?? ''));
        if ($telefono !== '' && !preg_match('/^[0-9+\s().-]{6,20}$/', $telefono)) {
            return $this->json(['error' => 'El teléfono no es válido'], 422);
        }

        $mensaje = trim((string) ($data['mensaje'] ?? ''));
        if (mb_strlen($mensaje) < 10 || mb_strlen($mensaje) > 2000) {
            return $this->json(['error' => 'El mensaje debe tener entre 10 y 2000 caracteres'], 422);
        }

        if (!$notifier->contactoNuevo($nombre, $email, $telefono !== '' ? $telefono : null, $mensaje)) {
            return $this->json(['error' => 'No se pudo enviar el mensaje. Inténtalo de nuevo más tarde.'], 503);
        }

        return $this->json(['message' => 'Mensaje enviado']);
    }
}