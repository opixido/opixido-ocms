<?php

class antiSpam
{

    public function genMailTo($email)
    {

        return '<a href="mailto:' . $email . '">' . $email . '</a>';
    }

}

