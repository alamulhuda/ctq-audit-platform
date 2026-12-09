/*
|--------------------------------------------------------------------------
| Routes file
|--------------------------------------------------------------------------
|
| The routes file is used for defining the HTTP routes.
|
*/

import router from '@adonisjs/core/services/router'

router.get('/', async ({ response }) => {
  return response.redirect('/login')
})

router.get('/login', async ({ inertia }) => {
  return inertia.render('Auth/Login', {
    canResetPassword: false,
    status: null,
  })
})
