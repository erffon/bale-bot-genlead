<?php
declare(strict_types=1);

use App\Bot\BotRuntime;
use App\Bot\UpdateContext;

return static function (UpdateContext $update, BotRuntime $runtime): bool {
    $contentPath = dirname(__DIR__, 2) . '/config/genlead.fa.json';
    $content = json_decode((string) file_get_contents($contentPath), true, 512, JSON_THROW_ON_ERROR);
    $settings = $content['settings'];
    $messages = $content['messages'];

    if ($update->chatId === null || $update->userId === null) {
        return false;
    }

    $scope = 'user:' . (string) $update->userId;
    $state = $runtime->states->get($scope) ?? [];
    $options = $update->messageThreadId === null ? [] : ['message_thread_id' => $update->messageThreadId];

    if ($update->type === 'message' && in_array($update->command, ['/start', '/restart'], true)) {
        $runtime->states->put($scope, ['step' => 'awaiting_phone']);
        $name = trim($update->firstName ?? 'دوست عزیز');
        $runtime->bot->sendMessage($update->chatId, str_replace('{{institute_name}}', $settings['institute_name'], $messages['intro_1']), $options);
        $runtime->bot->sendMessage($update->chatId, $messages['intro_2'], $options + [
            'reply_markup' => [
                'keyboard' => [[['text' => $messages['share_phone_button'], 'request_contact' => true]]],
                'resize_keyboard' => true,
                'one_time_keyboard' => true,
            ],
        ]);
        return true;
    }

    if ($update->type === 'message' && ($state['step'] ?? null) === 'awaiting_phone') {
        $contact = $update->data['contact'] ?? null;
        if (!is_array($contact) || !isset($contact['phone_number']) || (string) ($contact['user_id'] ?? '') !== (string) $update->userId) {
            $runtime->bot->sendMessage($update->chatId, $messages['phone_invalid'], $options);
            return true;
        }

        $runtime->states->put($scope, [
            'step' => 'awaiting_name',
            'phone' => (string) $contact['phone_number'],
            'consent' => true,
        ]);
        $runtime->bot->sendMessage($update->chatId, $messages['phone_received'], $options + ['reply_markup' => ['remove_keyboard' => true]]);
        $runtime->bot->sendMessage($update->chatId, $messages['ask_name'], $options);
        return true;
    }

    if ($update->type === 'message' && ($state['step'] ?? null) === 'awaiting_name') {
        $name = trim((string) ($update->text ?? ''));
        if ($name === '' || strlen($name) > 400 || $update->command !== null) {
            $runtime->bot->sendMessage($update->chatId, $messages['name_invalid'], $options);
            return true;
        }

        $firstName = trim($update->firstName ?? 'دوست عزیز');
        $prompt = str_replace('{{first_name}}', $firstName, $messages['join_prompt']);
        $runtime->leads->saveContact(
            $update->userId,
            (string) ($state['phone'] ?? ''),
            $name,
            !empty($state['consent'])
        );
        $runtime->states->put($scope, array_merge($state, ['step' => 'awaiting_channel', 'name' => $name]));
        $runtime->bot->sendMessage($update->chatId, $prompt, $options + [
            'reply_markup' => [
                'inline_keyboard' => [
                    [['text' => $messages['join_channel_button'], 'url' => $settings['channel_url']]],
                    [['text' => $messages['verify_join_button'], 'callback_data' => 'genlead:verify']],
                ],
            ],
        ]);
        return true;
    }

    if ($update->type === 'callback_query' && $update->callbackData === 'genlead:verify') {
        if ($update->callbackQueryId !== null) {
            $runtime->bot->answerCallbackQuery($update->callbackQueryId);
        }
        if (($state['step'] ?? null) === 'completed') {
            $runtime->bot->sendMessage($update->chatId, $messages['already_completed'], $options);
            return true;
        }
        if (($state['step'] ?? null) !== 'awaiting_channel') {
            $runtime->bot->sendMessage($update->chatId, $messages['restart'], $options);
            return true;
        }

        try {
            $member = (array) $runtime->bot->call('getChatMember', [
                'chat_id' => $settings['channel_id'],
                'user_id' => $update->userId,
            ]);
        } catch (\Throwable $exception) {
            $runtime->logger->warning('Channel membership check failed', ['exception' => get_class($exception)]);
            $runtime->bot->sendMessage($update->chatId, $messages['verification_error'], $options);
            return true;
        }

        $status = (string) ($member['status'] ?? '');
        $isMember = in_array($status, ['creator', 'owner', 'administrator', 'member'], true)
            || ($status === 'restricted' && !empty($member['is_member']));
        if (!$isMember) {
            $runtime->bot->sendMessage($update->chatId, $messages['not_joined'], $options + [
                'reply_markup' => [
                    'inline_keyboard' => [
                        [['text' => $messages['join_channel_button'], 'url' => $settings['channel_url']]],
                        [['text' => $messages['verify_join_button'], 'callback_data' => 'genlead:verify']],
                    ],
                ],
            ]);
            return true;
        }

        $runtime->leads->markChannelVerified($update->userId, (string) $settings['discount_code']);
        $runtime->states->put($scope, array_merge($state, ['step' => 'completed', 'channel_join_verified' => true]));
        $firstName = trim((string) ($state['name'] ?? $update->firstName ?? 'دوست عزیز'));
        $gift = strtr($messages['gift'], [
            '{{first_name}}' => $firstName,
            '{{discount_code}}' => $settings['discount_code'],
            '{{discount_description}}' => $settings['discount_description'],
            '{{discount_terms}}' => $settings['discount_terms'],
        ]);
        $runtime->bot->sendMessage($update->chatId, $gift, $options);
        $runtime->logger->info('GenLead offer delivered', ['lead_stage' => 'completed']);
        return true;
    }

    if (($state['step'] ?? null) !== null) {
        $runtime->bot->sendMessage($update->chatId, $messages['fallback'], $options);
        return true;
    }

    return false;
};
