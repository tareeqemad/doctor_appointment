<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware 'people', on every clinic page: the routes under `{people}` speak the clinic's word for
 * the people it sees (Settings → Words & display), /clients/… in a therapy practice, /patients/… in a
 * medical one.
 *
 *  - route('patients.show', …) makes the clinic's address, on any page (the word is a URL default);
 *  - a page opened with the other word (an old bookmark, a link from before the setting changed) goes to
 *    the clinic's own address; a form sent from such a page is still taken;
 *  - controllers never see the word: it isn't one of their parameters.
 *
 * In the browser the same addresses come from peoplePath() (useWords). The word is PeopleTerm::path().
 */
class UseClinicPeopleWord
{
    public function handle(Request $request, Closure $next): Response
    {
        $word = app('clinic.display')['words']['people'];
        URL::defaults(['people' => $word]);

        $route = $request->route();
        if (! $route->hasParameter('people')) {
            return $next($request);
        }

        $asked = $route->parameter('people');
        if ($asked !== $word && $request->isMethod('GET')) {
            $query = $request->getQueryString();

            // temporary: the clinic may change its word again, and a browser keeps a permanent redirect
            return redirect()->to('/'.$word.substr($request->getPathInfo(), strlen('/'.$asked)).($query ? "?{$query}" : ''));
        }
        $route->forgetParameter('people');

        return $next($request);
    }
}
