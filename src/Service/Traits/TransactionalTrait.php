<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Service\Traits;

use Headio\Phalcon\ServiceLayer\Model\ModelInterface;
use Phalcon\Mvc\Model\Transaction\Failed as TransactionFailed;
use Phalcon\Mvc\Model\TransactionInterface;
use Throwable;

/**
 * Runs the writes of a service in transactions.
 *
 * @property \Phalcon\Mvc\Model\Transaction\ManagerInterface $transactionManager
 */
trait TransactionalTrait
{
    /**
     * Run a callback in a transaction and return its result. The transaction
     * is committed when the callback returns, and rolled back when it returns
     * false (a transaction failed exception is thrown) or throws (the same
     * exception is thrown again).
     *
     * The callback receives the transaction, to attach to the models it
     * writes with setTransaction().
     *
     * Inside another transaction of the transaction manager, the callback
     * joins that one: only the outermost call commits or rolls back. Let the
     * exception of an inner call through; if the outer callback catches it,
     * whatever the inner call had already written is committed.
     *
     * @template T
     *
     * @param callable(TransactionInterface): T $callback
     *
     * @return T
     *
     * @throws TransactionFailed
     */
    protected function transactional(callable $callback): mixed
    {
        $manager = $this->transactionManager;
        $joined = $manager->has();
        $transaction = $manager->get();

        if (!$joined) {
            $transaction->throwRollbackException(true);
        }

        try {
            $result = $callback($transaction);

            if (false === $result) {
                throw new TransactionFailed('Transaction aborted');
            }
        } catch (Throwable $exception) {
            /**
             * The manager no longer has the transaction if the
             * callback rolled it back itself.
             */
            if (!$joined && $manager->has()) {
                try {
                    $transaction->throwRollbackException(false)->rollback();
                } catch (Throwable) {
                    // e.g. the database already rolled back after a deadlock;
                    // the exception that caused it says more
                }
            }

            throw $exception;
        }

        if (!$joined) {
            $transaction->commit();
        }

        return $result;
    }

    /**
     * Delete an existing record; returns true on success
     * and throws a transaction failed exception on failure.
     *
     * @throws TransactionFailed
     */
    protected function delete(ModelInterface $model): bool
    {
        return $this->transactional(
            static function (TransactionInterface $transaction) use ($model): bool {
                $model->setTransaction($transaction);

                return $model->delete()
                    ?: throw new TransactionFailed('Unable to delete record.', $model);
            }
        );
    }

    /**
     * Persist a new model; returns true on success
     * and throws a transaction failed exception on failure.
     *
     * @throws TransactionFailed
     */
    protected function insert(ModelInterface $model): bool
    {
        return $this->transactional(
            static function (TransactionInterface $transaction) use ($model): bool {
                $model->setTransaction($transaction);

                return $model->create()
                    ?: throw new TransactionFailed('Unable to create new record.', $model);
            }
        );
    }

    /**
     * Update an existing model instance; returns true on success
     * and throws a transaction failed exception on failure.
     *
     * @throws TransactionFailed
     */
    protected function update(ModelInterface $model): bool
    {
        return $this->transactional(
            static function (TransactionInterface $transaction) use ($model): bool {
                $model->setTransaction($transaction);

                return $model->update()
                    ?: throw new TransactionFailed('Unable to update record.', $model);
            }
        );
    }
}
