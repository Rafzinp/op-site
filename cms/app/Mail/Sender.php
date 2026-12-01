<?php
namespace Oslo\Mail;

interface Sender
{
    /** @throws \Throwable when the message was not accepted */
    public function send(Message $message): void;
}
