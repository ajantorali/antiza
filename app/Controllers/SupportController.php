<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Csrf;
use App\Helpers\Response;
use App\Helpers\Url;
use PDO;
use RuntimeException;
use Throwable;

final class SupportController extends Controller
{
    public function index(): void
    {
        $context = $this->ownerContext();
        $ticketsQuery = $this->db->prepare(
            'SELECT id,subject,message,status,priority,created_at,updated_at
             FROM support_tickets WHERE business_id=:business_id
             ORDER BY updated_at DESC,id DESC LIMIT 50'
        );
        $ticketsQuery->execute(['business_id' => $context['business']['id']]);
        $tickets = $ticketsQuery->fetchAll(PDO::FETCH_ASSOC);
        $replies = [];
        if ($tickets !== []) {
            $ticketIds = array_map(static fn(array $ticket): int => (int) $ticket['id'], $tickets);
            $placeholders = implode(',', array_fill(0, count($ticketIds), '?'));
            $replyQuery = $this->db->prepare(
                'SELECT r.ticket_id,r.sender_type,r.message,r.created_at,u.name AS sender_name
                 FROM support_ticket_replies r LEFT JOIN users u ON u.id=r.user_id
                 WHERE r.ticket_id IN (' . $placeholders . ')
                 ORDER BY r.ticket_id,r.id'
            );
            $replyQuery->execute($ticketIds);
            foreach ($replyQuery->fetchAll(PDO::FETCH_ASSOC) as $reply) {
                $replies[(int) $reply['ticket_id']][] = $reply;
            }
        }

        $flash = (string) ($_SESSION['support_message'] ?? '');
        $error = (string) ($_SESSION['support_error'] ?? '');
        unset($_SESSION['support_message'], $_SESSION['support_error']);
        $this->render('operations/support', [
            'authenticated' => true,
            'activeNav' => 'support',
            'business' => $context['business'],
            'tickets' => $tickets,
            'replies' => $replies,
            'flash' => $flash,
            'error' => $error,
            'title' => 'Support - Antiza',
        ]);
    }

    public function createTicket(): void
    {
        $context = $this->ownerContext();
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $this->fail('Your session expired.');
        }
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));
        $priority = (string) ($_POST['priority'] ?? 'normal');
        if (mb_strlen($subject) < 4 || mb_strlen($subject) > 180 || mb_strlen($message) < 10 || mb_strlen($message) > 10000) {
            $this->fail('Enter a subject (4–180 characters) and describe the issue (10–10,000 characters).');
        }
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
            $this->fail('Choose a valid priority.');
        }

        $this->db->prepare(
            'INSERT INTO support_tickets (business_id,user_id,subject,message,priority)
             VALUES (:business_id,:user_id,:subject,:message,:priority)'
        )->execute([
            'business_id' => $context['business']['id'],
            'user_id' => $context['user_id'],
            'subject' => $subject,
            'message' => $message,
            'priority' => $priority,
        ]);
        $_SESSION['support_message'] = 'Your support ticket has been submitted.';
        $this->redirect('/support');
    }

    public function reply(): void
    {
        $context = $this->ownerContext();
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $this->fail('Your session expired.');
        }
        $ticketId = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT);
        $message = trim((string) ($_POST['message'] ?? ''));
        if ($ticketId === false || $ticketId < 1 || mb_strlen($message) < 2 || mb_strlen($message) > 10000) {
            $this->fail('Enter a reply between 2 and 10,000 characters.');
        }

        $this->db->beginTransaction();
        try {
            $ticketQuery = $this->db->prepare(
                'SELECT id,status FROM support_tickets WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $ticketQuery->execute(['id' => $ticketId, 'business_id' => $context['business']['id']]);
            $ticket = $ticketQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ticket) {
                throw new RuntimeException('Support ticket not found in this workspace.');
            }
            if ($ticket['status'] === 'closed') {
                throw new RuntimeException('This ticket is closed. Submit a new ticket if you still need help.');
            }
            $this->db->prepare(
                'INSERT INTO support_ticket_replies (ticket_id,sender_type,user_id,message)
                 VALUES (:ticket_id,"business",:user_id,:message)'
            )->execute(['ticket_id' => $ticketId, 'user_id' => $context['user_id'], 'message' => $message]);
            $this->db->prepare('UPDATE support_tickets SET status="open" WHERE id=:id')->execute(['id' => $ticketId]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($error instanceof RuntimeException) {
                $this->fail($error->getMessage());
            }
            throw $error;
        }

        $_SESSION['support_message'] = 'Your reply has been sent to the support team.';
        $this->redirect('/support');
    }

    private function ownerContext(): array
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $owner = $this->db->prepare(
            'SELECT 1 FROM business_users bu JOIN roles r ON r.id=bu.role_id
             WHERE bu.business_id=:business_id AND bu.user_id=:user_id
               AND bu.status="active" AND r.slug="owner" LIMIT 1'
        );
        $owner->execute(['business_id' => $business['id'], 'user_id' => $userId]);
        if (!$owner->fetchColumn()) {
            Response::html('Only the business owner can contact platform support.', 403);
            exit;
        }
        return ['business' => $business, 'user_id' => $userId];
    }

    private function fail(string $message): never
    {
        $_SESSION['support_error'] = $message;
        $this->redirect('/support');
    }
}
