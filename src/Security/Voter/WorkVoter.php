<?php

namespace App\Security\Voter;

use App\Entity\User;
use App\Entity\Work;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * A work entry can only be edited or deleted by the user it belongs to.
 *
 * @extends Voter<string, Work>
 */
final class WorkVoter extends Voter
{
    public const OWNER = 'WORK_OWNER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::OWNER === $attribute && $subject instanceof Work;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User
            && null !== $user->getId()
            && $subject->getUser()?->getId() === $user->getId();
    }
}
