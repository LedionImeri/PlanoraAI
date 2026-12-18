<?php
declare(strict_types=1);

/**
 * AI chatbot conversations (ai_conversations + ai_messages).
 */
final class Conversation
{
    public static function list(int $userId): array
    {
        return Database::all(
            'SELECT c.id, c.title, c.updated_at, COUNT(m.id) AS message_count
             FROM ai_conversations c LEFT JOIN ai_messages m ON m.conversation_id = c.id
             WHERE c.user_id = ? GROUP BY c.id ORDER BY c.updated_at DESC, c.id DESC LIMIT 100',
            [$userId]
        );
    }

    public static function find(int $userId, int $id): ?array
    {
        return Database::one('SELECT * FROM ai_conversations WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    public static function create(int $userId, string $title): int
    {
        return Database::insert('INSERT INTO ai_conversations (user_id, title) VALUES (?, ?)', [$userId, mb_substr($title, 0, 160)]);
    }

    public static function rename(int $userId, int $id, string $title): void
    {
        Database::query('UPDATE ai_conversations SET title = ? WHERE id = ? AND user_id = ?', [mb_substr(trim($title), 0, 160), $id, $userId]);
    }

    public static function delete(int $userId, int $id): void
    {
        Database::query('DELETE FROM ai_conversations WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    public static function messages(int $conversationId, int $limit = 200): array
    {
        return Database::all(
            'SELECT id, role, content, model, created_at FROM ai_messages WHERE conversation_id = ? ORDER BY id LIMIT ' . (int) $limit,
            [$conversationId]
        );
    }

    /** Last N messages, oldest first, for the model context window. */
    public static function history(int $conversationId, int $n = 16): array
    {
        $rows = Database::all(
            'SELECT role, content FROM ai_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT ' . (int) $n,
            [$conversationId]
        );
        return array_reverse($rows);
    }

    public static function addMessage(int $conversationId, string $role, string $content, ?string $model = null, ?array $usage = null): int
    {
        $id = Database::insert(
            'INSERT INTO ai_messages (conversation_id, role, content, model, prompt_tokens, completion_tokens) VALUES (?, ?, ?, ?, ?, ?)',
            [$conversationId, $role, $content, $model, $usage['prompt_tokens'] ?? null, $usage['completion_tokens'] ?? null]
        );
        Database::query('UPDATE ai_conversations SET updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$conversationId]);
        return $id;
    }
}
