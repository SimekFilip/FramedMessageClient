<?php

declare(strict_types=1);

namespace App\Server;

use App\Encoding\EncodingConverter;
use App\Logging\Logger;
use App\Persistence\MessageFileWriter;
use App\Persistence\PersistenceException;
use App\Persistence\TransactionRepository;
use App\Protocol\Frame;
use App\Transaction\InvalidTransactionException;
use App\Transaction\TransactionParser;

/**
 * Decodes one frame and persists it: first to the output file, then to the database.
 * The two writes are not atomic.
 */
final readonly class MessageProcessor
{
    public function __construct(
        private EncodingConverter $encodingConverter,
        private MessageFileWriter $fileWriter,
        private TransactionParser $transactionParser,
        private TransactionRepository $repository,
        private Logger $logger,
    ) {
    }

    /**
     * Invalid message content is logged and skipped, because the frame boundary is still intact.
     * Message contents are deliberately never logged.
     *
     * @throws PersistenceException
     */
    public function process(Frame $frame): void
    {
        $message = $this->encodingConverter->toUtf8($frame->payload);

        if (strpbrk($message, "\r\n") !== false) {
            $this->logger->warning('Message rejected: it contains a line break');

            return;
        }

        $this->fileWriter->append($message);

        try {
            $transaction = $this->transactionParser->parse($message);
        } catch (InvalidTransactionException $exception) {
            $this->logger->warning('Invalid transaction, not stored in database: ' . $exception->getMessage());

            return;
        }

        if ($transaction !== null) {
            $this->repository->insert($transaction);
        }
    }
}
