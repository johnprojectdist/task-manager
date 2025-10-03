        </main>

        <footer class="bg-light text-center text-lg-start mt-5">
            <div class="container p-4">
                <div class="row">
                    <div class="col-lg-6 col-md-12 mb-4 mb-md-0">
                        <h5 class="text-uppercase">Task Manager</h5>
                        <p>A robust web-based platform designed to simplify task organization and collaboration for teams.</p>
                    </div>
                    <!-- <div class="col-lg-3 col-md-6 mb-4 mb-md-0">
                        <h5 class="text-uppercase">Links</h5>
                        <ul class="list-unstyled mb-0">
                            <li><a href="/" class="text-dark">Home</a></li>
                            <li><a href="/about" class="text-dark">About</a></li>
                            <li><a href="/contact" class="text-dark">Contact</a></li>
                        </ul>
                    </div> -->
                    <!-- <div class="col-lg-3 col-md-6 mb-4 mb-md-0">
                        <h5 class="text-uppercase">Team</h5>
                        <ul class="list-unstyled">
                            <li>Devdath S Nair</li>
                            <li>John Sijo Karakunnel</li>
                            <li>Allan Sherin</li>
                            <li>Sanrose Thomas</li>
                        </ul>
                    </div> -->
                </div>
            </div>
            <div class="text-center p-3 bg-dark text-white">
                © <?php echo date('Y'); ?> Task Manager. All rights reserved.
            </div>
        </footer>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        <script src="/task-manager/assets/js/main.js"></script>
        <?php if (isset($additionalScripts)): ?>
            <?php foreach ($additionalScripts as $script): ?>
                <script src="<?php echo $script; ?>"></script>
            <?php endforeach; ?>
        <?php endif; ?>
    </body>
</html>