<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ОНМК | Авторизация</title>

    <!-- Google Font: Source Sans Pro -->
    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="/js/plugins/fontawesome-free/css/all.min.css">
    <!-- icheck bootstrap -->
    <link rel="stylesheet" href="/js/plugins/icheck-bootstrap/icheck-bootstrap.min.css">
    <!-- Theme style -->
    <link rel="stylesheet" href="/css/adminlte.min.css">
    <script>
        (function () {
            try {
                var root = document.documentElement;
                var scale = localStorage.getItem('onmk_a11y_font_scale');
                if (scale !== '100' && scale !== '125' && scale !== '150') {
                    scale = '100';
                }
                root.classList.remove('a11y-font-100', 'a11y-font-125', 'a11y-font-150');
                root.classList.add('a11y-font-' + scale);
                if (localStorage.getItem('onmk_a11y_high_contrast') === '1') {
                    root.classList.add('a11y-high-contrast');
                }
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="{{ asset('css/accessibility.css') }}">
</head>
<body class="hold-transition login-page">
<div class="login-box">
    <div class="login-logo">
        <a href="{{route('auth.login')}}">Авторизация</a>
    </div>

    @if ($errors->any())
        @foreach ($errors->all() as $error)
            <div class="alert alert-danger">
                {{ $error }}
            </div>
        @endforeach
    @endif

    <!-- /.login-logo -->
    <div class="card">
        <div class="card-body login-card-body">
            <form action="/login" method="post">
                <div class="input-group mb-3">
                    <input type="text"
                           name="login"
                           value="{{ old('login') }}"
                           class="form-control @error('login') is-invalid @enderror"
                           placeholder="Логин или Email"
                           autocomplete="username"
                           autofocus
                           required>
                    <div class="input-group-append">
                        <div class="input-group-text">
                            <span class="fas fa-user"></span>
                        </div>
                    </div>
                </div>
                <div class="input-group mb-3">
                    <input type="password"
                           name="password"
                           class="form-control @error('password') is-invalid @enderror"
                           placeholder="Пароль"
                           autocomplete="current-password"
                           required>
                    <div class="input-group-append">
                        <div class="input-group-text">
                            <span class="fas fa-lock"></span>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-8">
                        <div class="icheck-primary">
                            <input type="checkbox" id="remember" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                            <label for="remember">
                                Запомнить меня
                            </label>
                        </div>
                    </div>
                    <!-- /.col -->
                    <div class="col-4">
                        <button type="submit" class="btn btn-primary btn-block">{{ __('Log in') }}</button>
                    </div>
                    <!-- /.col -->
                </div>
                @csrf
            </form>


        </div>
        <!-- /.login-card-body -->
    </div>
</div>
<!-- /.login-box -->

<!-- jQuery -->
<script src="/js/plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="/js/plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- AdminLTE App -->
<script src="/js/adminlte.min.js"></script>
@include('layouts.accessibility')
<script src="{{ asset('js/accessibility.js') }}" defer></script>
</body>
</html>
